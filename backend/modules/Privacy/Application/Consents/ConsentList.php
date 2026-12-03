<?php

declare(strict_types=1);

namespace Modules\Privacy\Application\Consents;

use Illuminate\Support\Facades\DB;
use Modules\Employees\Contracts\EmployeeDirectory;
use Modules\Shared\Application\ListQuery;
use Modules\Shared\Application\Paginator;

/** GET /privacy/consents (spec 12 §2.1 item 4). */
final readonly class ConsentList
{
    public function __construct(private EmployeeDirectory $employees) {}

    public function page(ListQuery $query): Paginator
    {
        $builder = DB::table('prv_consents');
        if (isset($query->filters['employee_id'])) {
            $builder->where('employee_ulid', $query->filters['employee_id']);
        }
        if (isset($query->filters['purpose'])) {
            $builder->where('purpose', $query->filters['purpose']);
        }
        $total = (clone $builder)->count();
        $rows = $builder->orderByDesc('given_at')->orderByDesc('id')->forPage($query->pageNumber, $query->pageSize)->get();
        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'employee_id' => $row->employee_ulid,
                'employee_name' => $this->employees->find((string) $row->employee_ulid)?->displayName,
                'purpose' => $row->purpose,
                'given_at' => self::iso((string) $row->given_at),
                'withdrawn_at' => $row->withdrawn_at === null ? null : self::iso((string) $row->withdrawn_at),
                'active' => $row->withdrawn_at === null,
            ];
        }

        return new Paginator($items, $query->pageNumber, $query->pageSize, $total);
    }

    public static function iso(string $value): string
    {
        return (new \DateTimeImmutable($value, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
