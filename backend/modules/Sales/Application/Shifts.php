<?php

declare(strict_types=1);

namespace Modules\Sales\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Modules\Sales\Contracts\Events\ShiftClosed;
use Modules\Sales\Contracts\Events\ShiftOpened;
use Modules\Sales\Domain\Denominations;
use Modules\Sales\Domain\PanDetector;
use Modules\Sales\Infrastructure\Persistence\ReadingRecord;
use Modules\Sales\Infrastructure\Persistence\ShiftRecord;
use Modules\Settings\Contracts\SettingsReader;
use Modules\Shared\Application\EventBus;
use Modules\Shared\Application\TransactionManager;
use Modules\Shared\Domain\Clock;
use Modules\Shared\Domain\UlidGenerator;

/**
 * Shifts (spec 09 §4): open with a float, paid-in and paid-out, X-readings, and close with a denomination count,
 * the variance and the Z-reading. One open shift per terminal and per cashier (DB keys). A variance above the
 * `pos.variance_threshold_centavos` setting needs a supervisor authorization and a note. A supervisor may close
 * another cashier's abandoned shift with a note (ADR 030 item 6).
 */
final readonly class Shifts
{
    public const MAX_FLOAT = 100_000_000;

    public const MAX_MOVEMENT = 1_000_000;

    public function __construct(
        private PosSession $session,
        private Authorizations $authorizations,
        private TransactionManager $transactions,
        private SalesAudit $audit,
        private EventBus $events,
        private SettingsReader $settings,
        private UlidGenerator $ulids,
        private Clock $clock,
    ) {}

    public function open(int $openingFloatCentavos): ShiftRecord
    {
        $terminal = $this->session->terminal();
        $user = $this->session->user();
        if ($openingFloatCentavos < 0 || $openingFloatCentavos > self::MAX_FLOAT) {
            throw SalesErrors::field('VALIDATION_FAILED', 'opening_float_centavos', 'Enter an opening float from ₱0.00 to ₱1,000,000.00.');
        }

        return $this->transactions->run(function () use ($terminal, $user, $openingFloatCentavos): ShiftRecord {
            $now = $this->clock->now();
            $shift = new ShiftRecord;
            $shift->ulid = $this->ulids->generate()->value;
            $shift->terminal_ulid = $terminal->id;
            $shift->terminal_code = $terminal->code;
            $shift->cashier_user_ulid = $user->ulid;
            $shift->status = 'open';
            $shift->opened_at = $now->format('Y-m-d H:i:s.u');
            $shift->opening_float_centavos = $openingFloatCentavos;
            try {
                $shift->save();
            } catch (UniqueConstraintViolationException) {
                throw SalesErrors::shiftAlreadyOpen();
            }
            $this->audit->record('pos.shift.opened', SalesAudit::SHIFT, $shift->ulid, [], ['terminal' => $terminal->code, 'opening_float_centavos' => $openingFloatCentavos]);
            $event = new ShiftOpened($this->ulids->generate(), $now, $shift->ulid, $terminal->id, $user->ulid, $openingFloatCentavos);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return $shift;
        });
    }

    /** The open shift on the session terminal, or null. */
    public function current(): ?ShiftRecord
    {
        return ShiftRecord::query()->where('terminal_ulid', $this->session->terminal()->id)->where('status', 'open')->first();
    }

    /** A shift of the session terminal (BOLA, spec 09 acceptance 10). */
    public function find(string $shiftUlid): ShiftRecord
    {
        return ShiftRecord::query()->where('ulid', $shiftUlid)->where('terminal_ulid', $this->session->terminal()->id)->first()
            ?? throw SalesErrors::shiftNotFound();
    }

    public function recordMovement(string $shiftUlid, string $type, int $amountCentavos, string $reason): ShiftRecord
    {
        $shift = $this->find($shiftUlid);
        if ($shift->status !== 'open') {
            throw SalesErrors::noOpenShift();
        }
        if ($shift->cashier_user_ulid !== $this->session->user()->ulid) {
            throw SalesErrors::notYourShift();
        }
        if ($amountCentavos < 1 || $amountCentavos > self::MAX_MOVEMENT) {
            throw SalesErrors::field('VALIDATION_FAILED', 'amount_centavos', 'Enter an amount from ₱0.01 to ₱10,000.00.');
        }
        PanDetector::assertClean(['reason' => $reason]);

        return $this->transactions->run(function () use ($shift, $type, $amountCentavos, $reason): ShiftRecord {
            // Same shared lock as a sale: a movement can't land in a shift that is closing (its Z-reading is final).
            if (ShiftRecord::query()->whereKey($shift->id)->sharedLock()->value('status') !== 'open') {
                throw SalesErrors::noOpenShift();
            }
            DB::table('pos_cash_movements')->insert([
                'shift_id' => $shift->id, 'type' => $type, 'amount_centavos' => $amountCentavos, 'reason' => trim($reason),
                'created_by' => $this->session->user()->ulid, 'occurred_at' => $this->clock->now()->format('Y-m-d H:i:s.u'),
            ]);
            $this->audit->record('pos.cash.'.$type, SalesAudit::SHIFT, $shift->ulid, [], ['amount_centavos' => $amountCentavos], trim($reason));

            return $shift;
        });
    }

    public function xReading(string $shiftUlid): ReadingRecord
    {
        $shift = $this->find($shiftUlid);
        $this->assertCashierOrSupervisor($shift);

        return $this->transactions->run(fn (): ReadingRecord => $this->storeReading($shift, 'X', ReadingBuilder::build($shift)));
    }

    /**
     * @param  array<int, int>  $counts  denomination centavos => count
     * @return array{shift: ShiftRecord, reading: ReadingRecord}
     */
    public function close(string $shiftUlid, array $counts, ?string $note, ?string $authorizationUlid): array
    {
        $shift = $this->find($shiftUlid);
        $user = $this->session->user();
        $byOther = $shift->cashier_user_ulid !== $user->ulid;
        if ($byOther && ! $this->session->can('pos.authorize')) {
            throw SalesErrors::notYourShift();
        }
        $note = $note === null || trim($note) === '' ? null : trim($note);
        PanDetector::assertClean(['note' => $note]);
        if ($byOther && $note === null) {
            throw SalesErrors::field('VALIDATION_FAILED', 'note', 'Give a reason for closing another cashier\'s shift.');
        }
        $counted = Denominations::total($counts);

        return $this->transactions->run(function () use ($shift, $user, $byOther, $counts, $counted, $note, $authorizationUlid): array {
            $locked = ShiftRecord::query()->whereKey($shift->id)->lockForUpdate()->firstOrFail();
            if ($locked->status !== 'open') {
                throw SalesErrors::noOpenShift();
            }
            $expected = ReadingBuilder::ledger($locked)->expected();
            $variance = $counted - $expected;
            $threshold = (int) $this->settings->get('pos', 'variance_threshold_centavos');
            $authorizedBy = null;
            if (abs($variance) > $threshold) {
                if ($note === null) {
                    throw SalesErrors::field('VARIANCE_NEEDS_AUTHORIZATION', 'note', 'The variance is over the limit: add a note and a supervisor authorization.');
                }
                if ($authorizationUlid === null) {
                    throw SalesErrors::field('VARIANCE_NEEDS_AUTHORIZATION', 'authorization_id', 'The variance is over the limit: ask a supervisor to authorize it.');
                }
                $authorizedBy = $this->authorizations->consume($authorizationUlid, 'variance', 'shift', $locked->id, $locked->terminal_ulid);
            }

            $now = $this->clock->now()->format('Y-m-d H:i:s.u');
            foreach ($counts as $denomination => $count) {
                if ($count > 0) {
                    DB::table('pos_cash_counts')->insert(['shift_id' => $locked->id, 'denomination_centavos' => $denomination, 'count' => $count]);
                }
            }
            $locked->status = 'closed';
            $locked->closed_at = $now;
            $locked->expected_cash_centavos = $expected;
            $locked->counted_cash_centavos = $counted;
            $locked->variance_centavos = $variance;
            $locked->variance_note = $note;
            $locked->variance_authorized_by = $authorizedBy;
            $locked->closed_by = $byOther ? $user->ulid : null;
            $locked->version++;
            $locked->save();

            $data = ReadingBuilder::build($locked) + ['closing' => [
                'closed_at' => $now, 'closed_by' => $user->ulid, 'counted_centavos' => $counted, 'expected_centavos' => $expected,
                'variance_centavos' => $variance, 'variance_authorized_by' => $authorizedBy, 'counts' => $counts,
            ]];
            $reading = $this->storeReading($locked, 'Z', $data);
            $this->audit->record('pos.shift.closed', SalesAudit::SHIFT, $locked->ulid, ['status' => 'open'], [
                'status' => 'closed', 'expected_cash_centavos' => $expected, 'counted_cash_centavos' => $counted, 'variance_centavos' => $variance,
                'variance_authorized_by' => $authorizedBy, 'closed_by' => $locked->closed_by,
            ], $note);
            $event = new ShiftClosed($this->ulids->generate(), $this->clock->now(), $locked->ulid, $locked->terminal_ulid, $locked->cashier_user_ulid, $expected, $counted, $variance);
            $this->transactions->afterCommit(fn () => $this->events->publish($event));

            return ['shift' => $locked, 'reading' => $reading];
        });
    }

    private function assertCashierOrSupervisor(ShiftRecord $shift): void
    {
        if ($shift->cashier_user_ulid !== $this->session->user()->ulid && ! $this->session->can('pos.authorize')) {
            throw SalesErrors::notYourShift();
        }
    }

    /** @param  array<string, mixed>  $data */
    private function storeReading(ShiftRecord $shift, string $type, array $data): ReadingRecord
    {
        $reading = new ReadingRecord;
        $reading->ulid = $this->ulids->generate()->value;
        $reading->shift_id = $shift->id;
        $reading->type = $type;
        $reading->data = $data;
        $reading->generated_by = $this->session->user()->ulid;
        $reading->generated_at = $this->clock->now()->format('Y-m-d H:i:s.u');
        $reading->save();

        return $reading;
    }
}
