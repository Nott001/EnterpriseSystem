<?php

declare(strict_types=1);

namespace Modules\Privacy\Privacy;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** Requests, consents and legal holds that name the subject. Requester names and contacts are not re-exposed. */
final readonly class PrivacyPersonalData implements PersonalDataProvider
{
    public function module(): string
    {
        return 'privacy';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        $dsars = DB::table('prv_dsars')->where(function ($q) use ($subject): void {
            if ($subject->employeeUlid !== null) {
                $q->orWhere('subject_employee_ulid', $subject->employeeUlid);
            }
            if ($subject->userUlid !== null) {
                $q->orWhere('subject_user_ulid', $subject->userUlid);
            }
        })->orderBy('received_at')->get(['ulid', 'type', 'received_at', 'due_at', 'status', 'outcome', 'closed_at']);
        $consents = $subject->employeeUlid === null ? collect() : DB::table('prv_consents')
            ->where('employee_ulid', $subject->employeeUlid)->orderBy('given_at')
            ->get(['purpose', 'given_at', 'withdrawn_at', 'evidence']);
        $holds = DB::table('prv_legal_holds')->where(function ($q) use ($subject): void {
            if ($subject->employeeUlid !== null) {
                $q->orWhere(fn ($s) => $s->where('subject_type', 'employee')->where('subject_ulid', $subject->employeeUlid));
            }
            if ($subject->userUlid !== null) {
                $q->orWhere(fn ($s) => $s->where('subject_type', 'user')->where('subject_ulid', $subject->userUlid));
            }
        })->orderBy('placed_at')->get(['ulid', 'subject_type', 'reason', 'placed_at', 'released_at']);
        $acknowledgments = $subject->userUlid === null ? collect() : DB::table('prv_acknowledgments')
            ->where('user_ulid', $subject->userUlid)->orderBy('acknowledged_at')
            ->get(['notice_version', 'acknowledged_at', 'ip']);

        $dsarRows = $dsars->map(static fn (object $r): array => (array) $r)->all();
        $consentRows = $consents->map(static fn (object $r): array => (array) $r)->all();
        $holdRows = $holds->map(static fn (object $r): array => (array) $r)->all();
        $ackRows = $acknowledgments->map(static fn (object $r): array => (array) $r)->all();

        return new PersonalDataSet(
            json: ['dsars' => $dsarRows, 'consents' => $consentRows, 'legal_holds' => $holdRows, 'acknowledgments' => $ackRows],
            datasets: ['prv_dsars' => SubjectRows::from($dsars), 'prv_consents' => SubjectRows::from($consents), 'prv_legal_holds' => SubjectRows::from($holds), 'prv_acknowledgments' => SubjectRows::from($acknowledgments)],
        );
    }

    public function inventory(): array
    {
        $entries = [];
        foreach (['requester_name_enc' => 'pi', 'requester_contact_enc' => 'pi', 'subject_employee_ulid' => 'internal', 'subject_user_ulid' => 'internal', 'outcome' => 'pi', 'legal_basis_note' => 'internal'] as $field => $class) {
            $entries[] = new InventoryEntry('prv_dsars', $field, $class, 'Handling a data-subject request', 'Legal obligation', 'privacy.dsars', ['privacy.manage']);
        }
        $entries[] = new InventoryEntry('prv_consents', 'employee_ulid', 'internal', 'Recording consent', 'Consent', 'privacy.consents', ['privacy.manage', 'self.profile']);
        $entries[] = new InventoryEntry('prv_consents', 'purpose', 'internal', 'Recording consent', 'Consent', 'privacy.consents', ['privacy.manage', 'self.profile']);
        $entries[] = new InventoryEntry('prv_consents', 'evidence', 'pi', 'Proving consent', 'Consent', 'privacy.consents', ['privacy.manage']);
        $entries[] = new InventoryEntry('prv_legal_holds', 'subject_ulid', 'internal', 'Preserving records under a hold', 'Legal obligation', 'privacy.holds', ['privacy.manage']);
        $entries[] = new InventoryEntry('prv_legal_holds', 'reason', 'internal', 'Justifying a hold', 'Legal obligation', 'privacy.holds', ['privacy.manage']);
        $entries[] = new InventoryEntry('prv_acknowledgments', 'ip', 'internal', 'Proving notice acknowledgment', 'Legal obligation', 'privacy.acknowledgments', ['privacy.manage']);

        return $entries;
    }
}
