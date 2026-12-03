<?php

declare(strict_types=1);

namespace Modules\Employees\Http\Employees;

use Modules\Employees\Application\EmployeeFields;
use Modules\Employees\Domain\PersonName;
use Modules\Employees\Infrastructure\Persistence\EmployeeRecord;
use Modules\Employees\Infrastructure\Persistence\EmployeeSensitiveData;
use Modules\Identity\Contracts\CurrentUser;
use Modules\Identity\Contracts\LinkedAccount;
use Modules\Identity\Contracts\UserAccounts;

/**
 * The field set a caller sees is decided here from their permissions (AC-04, ADR 028 items 2–4): directory-only
 * callers get the number and name; employees.read gets the record with SPI masked.
 */
final readonly class EmployeePresenter
{
    public function __construct(
        private CurrentUser $current,
        private EmployeeSensitiveData $sensitive,
        private UserAccounts $accounts,
    ) {}

    public static function displayName(EmployeeRecord $e): string
    {
        return PersonName::display($e->first_name, $e->middle_name, $e->surname, $e->suffix);
    }

    /** @return list<string> The sensitive fields this caller may reveal. */
    public function revealable(): array
    {
        return EmployeeFields::revealable(fn (string $permission): bool => $this->current->can($permission));
    }

    /** @return array<string, mixed> */
    public function detail(EmployeeRecord $e): array
    {
        $account = $this->accounts->linkedAccounts([$e->ulid])[$e->ulid] ?? null;

        return [
            'id' => $e->ulid,
            'employee_no' => $e->employee_no,
            'first_name' => $e->first_name,
            'middle_name' => $e->middle_name,
            'surname' => $e->surname,
            'suffix' => $e->suffix,
            'display_name' => self::displayName($e),
            'sex' => $e->sex,
            'city' => $e->city,
            'province' => $e->province,
            'zip_code' => $e->zip_code,
            'department' => self::department($e),
            'position' => self::position($e),
            'employment_status' => $e->employment_status,
            'date_hired' => $e->date_hired,
            'date_separated' => $e->date_separated,
            'separation_reason' => $e->separation_reason,
            'status' => $e->status,
            'pay' => [
                'basic_rate_centavos' => $e->basic_rate_centavos,
                'honorarium_rate_centavos' => $e->honorarium_rate_centavos,
                'other_rate_centavos' => $e->other_rate_centavos,
                'default_basic_hours_x100' => $e->default_basic_hours_x100,
                'payroll_group' => $e->payroll_group,
                'bank_name' => $e->bank_name,
            ],
            'has_photo' => $e->photo_key !== null,
            'photo_consent_at' => $e->photo_consent_at === null ? null : self::isoTime($e->photo_consent_at),
            'linked_account' => $account === null ? null : self::account($account),
            'sensitive' => EmployeeSensitiveData::masked($this->sensitive->read($e)),
            'revealable' => $this->revealable(),
        ];
    }

    /**
     * List rows. Directory-only callers get id, employee_no and display_name whatever they ask for.
     *
     * @param  list<EmployeeRecord>  $employees
     * @return list<array<string, mixed>>
     */
    public function listItems(array $employees): array
    {
        if (! $this->current->can('employees.read')) {
            return array_map(fn (EmployeeRecord $e): array => [
                'id' => $e->ulid,
                'employee_no' => $e->employee_no,
                'display_name' => self::displayName($e),
            ], $employees);
        }

        $accounts = $this->accounts->linkedAccounts(array_map(fn (EmployeeRecord $e) => $e->ulid, $employees));

        return array_map(fn (EmployeeRecord $e): array => [
            'id' => $e->ulid,
            'employee_no' => $e->employee_no,
            'display_name' => self::displayName($e),
            'department' => self::department($e),
            'position' => self::position($e),
            'employment_status' => $e->employment_status,
            'status' => $e->status,
            'date_hired' => $e->date_hired,
            'has_photo' => $e->photo_key !== null,
            'has_account' => isset($accounts[$e->ulid]),
            // The active linked account, for the admin's "view as" button (ADR 040 item 6).
            'account_user_id' => isset($accounts[$e->ulid]) && $accounts[$e->ulid]->active ? $accounts[$e->ulid]->userUlid : null,
        ], $employees);
    }

    /** @return array{id: string, code: string, name: string} */
    private static function department(EmployeeRecord $e): array
    {
        return ['id' => $e->department->ulid, 'code' => $e->department->code, 'name' => $e->department->name];
    }

    /** @return array{id: string, code: string, title: string} */
    private static function position(EmployeeRecord $e): array
    {
        return ['id' => $e->position->ulid, 'code' => $e->position->code, 'title' => $e->position->title];
    }

    /** @return array{user_id: string, username: string, active: bool} */
    private static function account(LinkedAccount $account): array
    {
        return ['user_id' => $account->userUlid, 'username' => $account->username, 'active' => $account->active];
    }

    private static function isoTime(string $stored): string
    {
        return (new \DateTimeImmutable($stored, new \DateTimeZone('UTC')))->format('Y-m-d\TH:i:s.v\Z');
    }
}
