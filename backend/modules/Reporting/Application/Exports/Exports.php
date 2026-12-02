<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Exceptions\NotFound;
use Modules\Shared\Domain\Clock;

/**
 * Reading rpt_exports for its owner. Anyone else, and any expired export, gets 404 (ADR 035 item 13).
 *
 * @phpstan-type Export array{id: string, report: string, format: string, status: string, row_count: ?int, columns: list<string>, params: array<string, mixed>, reason: string, error: ?string, created_at: string, expires_at: ?string}
 */
final readonly class Exports
{
    public function __construct(private Clock $clock) {}

    /** @return array{rows: list<Export>, total: int} */
    public function mine(string $userUlid, int $page, int $size): array
    {
        $base = DB::table('rpt_exports')->where('user_ulid', $userUlid)->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', $this->now()));
        $rows = (clone $base)->orderByDesc('id')->forPage($page, $size)->get()->map(fn ($r) => self::present($r))->all();

        return ['rows' => array_values($rows), 'total' => (clone $base)->count()];
    }

    public function record(string $ulid, string $userUlid): \stdClass
    {
        $row = DB::table('rpt_exports')->where('ulid', $ulid)->where('user_ulid', $userUlid)->first();
        if ($row === null || ($row->expires_at !== null && (string) $row->expires_at <= $this->now())) {
            throw new NotFound('EXPORT_NOT_FOUND', 'No export of yours has this ID, or it has expired.');
        }

        return $row;
    }

    /** @return Export */
    public static function present(\stdClass $r): array
    {
        /** @var array<string, mixed> $params */
        $params = json_decode((string) $r->params, true, flags: JSON_THROW_ON_ERROR);
        /** @var list<string> $columns */
        $columns = $params['_columns'] ?? [];

        return [
            'id' => (string) $r->ulid, 'report' => (string) $r->report, 'format' => (string) $r->format, 'status' => (string) $r->status,
            'row_count' => $r->row_count === null ? null : (int) $r->row_count, 'columns' => $columns,
            'params' => array_filter($params, fn ($k) => ! str_starts_with((string) $k, '_'), ARRAY_FILTER_USE_KEY),
            'reason' => (string) $r->reason, 'error' => $r->error === null ? null : (string) $r->error,
            'created_at' => (string) self::iso($r->created_at), 'expires_at' => self::iso($r->expires_at),
        ];
    }

    /** @return array{params: array<string, mixed>, scope: ExportScope, columns: list<string>} */
    public static function stored(\stdClass $r): array
    {
        /** @var array{_scope: array{user: string, name: string, terminals: ?list<string>, permissions: list<string>}, _columns: list<string>} $params */
        $params = json_decode((string) $r->params, true, flags: JSON_THROW_ON_ERROR);
        $scope = ExportScope::fromArray($params['_scope']);
        $columns = $params['_columns'];
        unset($params['_scope'], $params['_columns']);

        return ['params' => $params, 'scope' => $scope, 'columns' => $columns];
    }

    public function now(): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->format('Y-m-d H:i:s.u');
    }

    public function later(int $hours): string
    {
        return $this->clock->now()->setTimezone(new \DateTimeZone('UTC'))->modify("+{$hours} hours")->format('Y-m-d H:i:s.u');
    }

    public static function iso(mixed $value): ?string
    {
        return $value === null ? null : (new \DateTimeImmutable((string) $value, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
