<?php

declare(strict_types=1);

namespace Modules\Reporting\Application\Exports;

use Modules\Audit\Contracts\AuditTrailExport;
use Modules\Employees\Contracts\EmployeeExportRows;
use Modules\Reporting\Application\AccessReviews\AccessReviews;
use Modules\Reporting\Application\Reports\EmployeeReports;
use Modules\Reporting\Application\Reports\PayrollReports;
use Modules\Reporting\Application\Reports\ReportQuery;
use Modules\Reporting\Application\Reports\SalesReports;
use Modules\Shared\Application\Exceptions\InvalidQueryParameter;
use Modules\Shared\Domain\Clock;

/**
 * Every exportable report (spec 11 §4 and §6, ADR 035 item 15). Report exports take the screen's query
 * parameters; `employees.directory`, `audit.logs` and `access.review` replace the interim exports of specs 06
 * and 07.
 */
final class ExportRegistry
{
    private const DAILY = ['sale_count', 'qty', 'gross_centavos', 'discount_centavos', 'net_centavos', 'vatable_centavos', 'vat_centavos',
        'vat_exempt_centavos', 'void_count', 'void_centavos', 'refund_count', 'refund_centavos', 'net_after_refunds_centavos', 'average_ticket_centavos'];

    private const PRODUCT = ['qty', 'gross_centavos', 'discount_centavos', 'net_centavos', 'refund_qty', 'refund_centavos', 'share_ppm'];

    private const PAY_MONEY = ['gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'taxable_centavos', 'tax_centavos',
        'loans_centavos', 'other_deductions_centavos', 'total_deductions_centavos', 'net_centavos'];

    private const GOVERNMENT_IDS = ['sss', 'tin', 'philhealth', 'pagibig'];

    private const READ_GOVERNMENT_IDS = ['employees.read_sensitive', 'employees.read_pay_ids'];

    /** @var array<string, ExportDefinition>|null */
    private ?array $definitions = null;

    public function __construct(
        private readonly SalesReports $sales,
        private readonly EmployeeReports $employees,
        private readonly PayrollReports $payroll,
        private readonly EmployeeExportRows $directory,
        private readonly AuditTrailExport $auditTrail,
        private readonly AccessReviews $reviews,
        private readonly Clock $clock,
    ) {}

    /** @return list<string> */
    public function keys(): array
    {
        return array_keys($this->all());
    }

    public function get(string $key): ?ExportDefinition
    {
        return $this->all()[$key] ?? null;
    }

    /** @return array<string, ExportDefinition> */
    private function all(): array
    {
        return $this->definitions ??= $this->build();
    }

    /** @return array<string, ExportDefinition> */
    private function build(): array
    {
        $defs = [];
        foreach ($this->salesExports() as $key => [$report, $view, $columns, $sensitive]) {
            [$sortable, $filters] = SalesReports::REPORTS[$report];
            $filters = array_values(array_diff($filters, ['view']));
            $defs[$key] = new ReportExport($key, ['reports.sales'], $columns, $sensitive, $sortable, $filters, true, [],
                function (ReportQuery $q, array $params, ExportScope $scope, array $columns) use ($report, $view): array {
                    $q = $view === null ? $q : new ReportQuery($q->range, $q->filters + ['view' => $view], $q->sort, $q->pageNumber, $q->pageSize);

                    return $this->sales->run($report, $q, $scope->terminals, in_array('reference', $columns, true));
                }, $this->clock, $report === 'transactions' ? 'today' : 'this_month');
        }

        $defs['employees.list'] = new ReportExport('employees.list', ['reports.employees'],
            ['id', 'employee_no', 'display_name', 'department', 'position', 'status', 'employment_status', 'date_hired', 'city', 'province', 'account_linked'],
            [], EmployeeReports::LIST_SORT, EmployeeReports::LIST_FILTERS, false, [],
            fn (ReportQuery $q) => $this->employees->list($q), $this->clock);
        $defs['employees.headcount'] = new ReportExport('employees.headcount', ['reports.employees'],
            ['department_id', 'department', 'headcount_start', 'headcount_end', 'hires', 'separations'], [], [], ['department'], true, [],
            fn (ReportQuery $q) => $this->employees->headcount($q), $this->clock);

        $hours = ['basic_hours_x100', 'honorarium_hours_x100', 'other_hours_x100'];
        $defs['payroll.register'] = new ReportExport('payroll.register', ['reports.payroll'],
            ['entry_id', 'employee_id', 'employee_no', 'employee_name', 'department_name', 'position_title', ...$hours, ...self::PAY_MONEY], [],
            PayrollReports::REGISTER_SORT, PayrollReports::REGISTER_FILTERS, false, ['run_id'],
            fn (ReportQuery $q, array $p) => $this->payroll->register(self::ulid($p, 'run_id'), $q), $this->clock);
        $defs['payroll.history'] = new ReportExport('payroll.history', ['reports.payroll'],
            ['entry_id', 'run_id', 'period_code', 'pay_date', 'employee_no', 'employee_name', ...self::PAY_MONEY], [], [], [], false, ['employee_id', 'year'],
            fn (ReportQuery $q, array $p) => $this->payroll->history(self::ulid($p, 'employee_id'), PayrollReports::year(self::string($p, 'year'), $this->year()), $q), $this->clock);
        $defs['payroll.remittances'] = new ReportExport('payroll.remittances', ['reports.payroll'],
            ['employee_id', 'employee_no', 'employee_name', 'entries', 'gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos', 'tax_centavos',
                'net_centavos', 'sss_masked', 'tin_masked', 'philhealth_masked', 'pagibig_masked', ...self::GOVERNMENT_IDS],
            array_fill_keys(self::GOVERNMENT_IDS, self::READ_GOVERNMENT_IDS), ['employee_no', 'employee_name'], [], false, ['month'],
            fn (ReportQuery $q, array $p, ExportScope $s, array $columns) => $this->payroll->remittances(
                PayrollReports::month(self::string($p, 'month') ?? substr(ReportQuery::today($this->clock), 0, 7)), $q,
                array_intersect(self::GOVERNMENT_IDS, $columns) !== []), $this->clock);
        $defs['payroll.ytd'] = new ReportExport('payroll.ytd', ['reports.payroll'],
            ['employee_id', 'employee_no', 'employee_name', 'entries', 'gross_centavos', 'sss_centavos', 'philhealth_centavos', 'pagibig_centavos',
                'non_taxable_contributions_centavos', 'taxable_centavos', 'tax_centavos'],
            [], PayrollReports::YTD_SORT, [], false, ['year'],
            fn (ReportQuery $q, array $p) => $this->payroll->yearToDate(PayrollReports::year(self::string($p, 'year'), $this->year()), $q), $this->clock);

        $defs['employees.directory'] = new DirectoryExport($this->directory);
        $defs['audit.logs'] = new AuditLogExport($this->auditTrail);
        $defs['access.review'] = new AccessReviewExport($this->reviews);

        return $defs;
    }

    /** @return array<string, array{0: string, 1: ?string, 2: list<string>, 3: array<string, list<string>>}> key => [report, view, columns, sensitive] */
    private function salesExports(): array
    {
        $scope = ['id', 'sale_id', 'receipt_no', 'completed_at', 'terminal_code'];

        return [
            'sales.transactions' => ['transactions', null, ['id', 'receipt_no', 'completed_at', 'terminal_id', 'terminal_code', 'profile_id', 'profile_name', 'cashier_id',
                'cashier_name', 'qty', 'gross_centavos', 'discount_centavos', 'net_centavos', 'payment_methods', 'status'], []],
            'sales.daily' => ['daily', null, ['date', ...self::DAILY], []],
            'sales.by-product' => ['by-product', null, ['id', 'sku', 'name', 'page_name', ...self::PRODUCT], []],
            'sales.by-page' => ['by-page', null, ['page_name', ...self::PRODUCT], []],
            'sales.by-profile' => ['by-profile', null, ['id', 'profile_name', ...self::DAILY, 'share_ppm'], []],
            'sales.by-cashier' => ['by-cashier', null, ['id', 'cashier_name', ...self::DAILY, 'share_ppm'], []],
            'sales.by-terminal' => ['by-terminal', null, ['id', 'terminal_code', ...self::DAILY, 'share_ppm'], []],
            'sales.discounts' => ['discounts', 'types', ['discount_code', 'line_count', 'discount_centavos', 'vat_exempt_centavos'], []],
            'sales.discount-lines' => ['discounts', 'lines', [...array_slice($scope, 1), 'line_no', 'sku', 'name', 'qty', 'discount_code', 'discount_kind',
                'gross_centavos', 'discount_centavos', 'net_centavos', 'vat_exempt', 'reference'], ['reference' => ['sales.read_discount_references']]],
            'sales.payments' => ['payments', 'methods', ['method', 'payment_count', 'amount_centavos'], []],
            'sales.payment-references' => ['payments', 'references', [...array_slice($scope, 1), 'method', 'provider', 'reference_no', 'card_brand', 'card_last4', 'amount_centavos'], []],
            'sales.voids-refunds' => ['voids-refunds', null, ['kind', 'id', 'sale_id', 'receipt_no', 'occurred_at', 'terminal_code', 'cashier_id', 'cashier_name',
                'amount_centavos', 'method', 'reason', 'authorized_by', 'authorized_by_name'], []],
            'sales.readings' => ['readings', null, ['id', 'type', 'generated_at', 'generated_by', 'shift_id', 'terminal_code', 'cashier_id', 'opened_at', 'closed_at',
                'sale_count', 'net_centavos', 'expected_cash_centavos', 'counted_cash_centavos', 'variance_centavos'], []],
            'sales.heatmap' => ['heatmap', null, ['weekday', 'sale_count', 'net_centavos', ...array_map(fn (int $h) => sprintf('h%02d', $h), range(0, 23))], []],
        ];
    }

    private function year(): int
    {
        return (int) substr(ReportQuery::today($this->clock), 0, 4);
    }

    /** @param array<string, mixed> $params */
    private static function string(array $params, string $name): ?string
    {
        $value = $params[$name] ?? null;
        if ($value !== null && ! is_string($value)) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', "params.{$name} must be a single value.", ['parameter' => "params.{$name}"]);
        }

        return $value;
    }

    /** @param array<string, mixed> $params */
    private static function ulid(array $params, string $name): string
    {
        $value = self::string($params, $name);
        if ($value === null || preg_match('/^[0-9A-HJKMNP-TV-Z]{26}$/', $value) !== 1) {
            throw new InvalidQueryParameter('INVALID_QUERY_PARAMETER', "params.{$name} is required and must be a ULID.", ['parameter' => "params.{$name}"]);
        }

        return $value;
    }
}
