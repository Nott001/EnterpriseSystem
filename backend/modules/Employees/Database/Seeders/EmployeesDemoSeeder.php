<?php

declare(strict_types=1);

namespace Modules\Employees\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Modules\Employees\Application\Employees\EmployeeRegistry;
use Modules\Employees\Application\Organisation\OrganisationUnits;
use Modules\Employees\Application\Photos\EmployeePhotos;
use Modules\Employees\Http\Employees\EmployeeRules;
use Modules\Employees\Infrastructure\Persistence\DepartmentRecord;
use Modules\Employees\Infrastructure\Persistence\PositionRecord;
use Modules\Identity\Contracts\DemoActor;
use Modules\Shared\Infrastructure\Demo\DemoPictures;
use RuntimeException;

/**
 * Demo staff for the staging demo (ADR 038): five departments, eight positions and invented employees with drawn
 * avatars, registered through the same registry, rules and photo pipeline as the HR screens. Names, IDs, phone
 * numbers and addresses are invented; emails use example.com. Runs once: it stops if the KITCHEN department exists.
 */
final class EmployeesDemoSeeder extends Seeder
{
    /** Recorded as the creator: a seeder has no signed-in user. */
    public const SEED_ACTOR = '00000000000000000000000000';

    private const DEPARTMENTS = ['KITCHEN' => 'Kitchen', 'STORE' => 'Store operations', 'BOOKS' => 'Bookstore', 'FIN' => 'Finance and admin', 'HR' => 'Human resources',
        'CAFE' => 'Café', 'MART' => 'Mini-mart'];

    /** code => [title, department, hourly rate in centavos] */
    private const POSITIONS = [
        'COOK' => ['Cook', 'KITCHEN', 11_000], 'CREW' => ['Service crew', 'STORE', 9_500], 'CASHIER' => ['Cashier', 'STORE', 10_000],
        'STORESUP' => ['Store supervisor', 'STORE', 15_500], 'BOOKSELLER' => ['Bookseller', 'BOOKS', 10_500],
        'ACCOUNTANT' => ['Accountant', 'FIN', 21_000], 'PAYCLERK' => ['Payroll clerk', 'FIN', 14_000], 'HRSPEC' => ['HR specialist', 'HR', 16_500],
        'BARISTA' => ['Barista', 'CAFE', 10_500], 'BAKER' => ['Baker', 'CAFE', 11_500], 'MARTCLERK' => ['Mini-mart clerk', 'MART', 9_800],
        'STOCKMAN' => ['Stock keeper', 'MART', 9_800],
    ];

    /** [first, middle, surname, sex, position] */
    private const PEOPLE = [
        ['Maria', 'Santos', 'Dela Cruz', 'female', 'CASHIER'], ['Jose', 'Garcia', 'Ramos', 'male', 'COOK'],
        ['Ana', 'Lopez', 'Villanueva', 'female', 'CREW'], ['Mark', 'Reyes', 'Aquino', 'male', 'STORESUP'],
        ['Liza', 'Mendoza', 'Navarro', 'female', 'BOOKSELLER'], ['Paolo', 'Castro', 'Fernandez', 'male', 'ACCOUNTANT'],
        ['Grace', 'Torres', 'Bautista', 'female', 'HRSPEC'], ['Ramon', 'Diaz', 'Salazar', 'male', 'COOK'],
        ['Kristine', 'Flores', 'Pascual', 'female', 'CASHIER'], ['Noel', 'Rivera', 'Domingo', 'male', 'CREW'],
        ['Joy', 'Gomez', 'Mercado', 'female', 'PAYCLERK'], ['Arnel', 'Cruz', 'Manalo', 'male', 'CREW'],
        ['Rhea', 'Morales', 'Valdez', 'female', 'BOOKSELLER'], ['Dennis', 'Ortiz', 'Soriano', 'male', 'COOK'],
        ['Camille', 'Herrera', 'Lim', 'female', 'CREW'], ['Victor', 'Aguilar', 'Tan', 'male', 'CASHIER'],
        ['Rowena', 'Santiago', 'Ocampo', 'female', 'COOK'], ['Jerome', 'Padilla', 'Gutierrez', 'male', 'STORESUP'],
        ['Mae', 'Ramirez', 'Castillo', 'female', 'CREW'], ['Alvin', 'Robles', 'De Leon', 'male', 'BOOKSELLER'],
        ['Sheila', 'Velasco', 'Marquez', 'female', 'ACCOUNTANT'], ['Ronnie', 'Medina', 'Sison', 'male', 'CREW'],
        ['Tess', 'Cabrera', 'Ignacio', 'female', 'CASHIER'], ['Edwin', 'Galang', 'Javier', 'male', 'COOK'],
    ];

    private const CITIES = [['Quezon City', 'Metro Manila', '1100'], ['Makati', 'Metro Manila', '1200'], ['Pasig', 'Metro Manila', '1600'], ['Antipolo', 'Rizal', '1870'], ['Bacoor', 'Cavite', '4102']];

    /** First names and surnames for the staff after PEOPLE (ADR 039), combined in a fixed order. */
    private const MORE_FEMALE = ['Andrea', 'Bea', 'Cathy', 'Diane', 'Ella', 'Faith', 'Gina', 'Hazel', 'Iris', 'Jasmine', 'Karen', 'Lorna', 'Nina', 'Olive', 'Pia', 'Queenie', 'Rose', 'Sarah'];

    private const MORE_MALE = ['Adrian', 'Bryan', 'Carlo', 'Dan', 'Elmer', 'Francis', 'Gilbert', 'Harold', 'Ian', 'Jake', 'Kevin', 'Leo', 'Miguel', 'Nestor', 'Oscar', 'Rey', 'Samuel', 'Troy'];

    private const MORE_SURNAMES = ['Abad', 'Bernardo', 'Concepcion', 'Dimaculangan', 'Evangelista', 'Francisco', 'Guevarra', 'Hernandez', 'Ilagan', 'Jimenez', 'Katigbak', 'Lacson', 'Macaraeg', 'Nepomuceno', 'Olivares', 'Panganiban', 'Quiambao', 'Roxas'];

    private const MORE_POSITIONS = ['BARISTA', 'MARTCLERK', 'CREW', 'COOK', 'BAKER', 'CASHIER', 'STOCKMAN', 'BARISTA', 'CREW', 'MARTCLERK', 'BOOKSELLER', 'CASHIER'];

    /** Indexes (from 0) of the staff who have left, with the reason, archived after registration. */
    private const SEPARATED = [9 => 'Resigned to study full time', 27 => 'End of probationary contract', 41 => 'Moved to another city', 52 => 'Resigned for a new job'];

    /** How many people to register (PEOPLE first, then generated ones); the test uses fewer. */
    public int $count = 60;

    public function __construct(
        private readonly OrganisationUnits $units,
        private readonly EmployeeRegistry $registry,
        private readonly EmployeePhotos $photos,
    ) {}

    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        if (DB::table('hr_departments')->where('code', 'KITCHEN')->exists()) {
            return;
        }

        /** @var array<string, DepartmentRecord> $departments */
        $departments = [];
        foreach (self::DEPARTMENTS as $code => $name) {
            $departments[$code] = $this->units->createDepartment(['code' => $code, 'name' => $name]);
        }
        /** @var array<string, PositionRecord> $positions */
        $positions = [];
        foreach (self::POSITIONS as $code => [$title, $department]) {
            $positions[$code] = $this->units->createPosition(['code' => $code, 'title' => $title, 'department_id' => $departments[$department]->ulid]);
        }

        $registered = [];
        foreach (array_slice(self::people(), 0, $this->count) as $i => [$first, $middle, $surname, $sex, $position]) {
            [$title, $department, $rate] = self::POSITIONS[$position];
            [$city, $province, $zip] = self::CITIES[$i % count(self::CITIES)];
            $n = $i + 1;
            $input = Validator::make([
                'first_name' => $first, 'middle_name' => $middle, 'surname' => $surname, 'sex' => $sex,
                'birthdate' => sprintf('%d-%02d-%02d', 1975 + ($i * 7) % 26, 1 + $i % 12, 1 + ($i * 5) % 28),
                'civil_status' => ['single', 'married'][$i % 2], 'dependents' => $i % 3,
                'mobile' => sprintf('0917%07d', 1_000_000 + $n * 7_919), 'personal_email' => sprintf('%s.%s%s@example.com', strtolower($first), strtolower(str_replace(' ', '', $surname)), $i < count(self::PEOPLE) ? '' : $n),
                'street' => sprintf('%d Sampaguita St.', 10 + $n), 'barangay' => 'San Isidro', 'city' => $city, 'province' => $province, 'zip_code' => $zip,
                'sss' => sprintf('34-%07d-%d', 1_000_000 + $n, $n % 10), 'tin' => sprintf('%03d-%03d-%03d', 100 + $n, 200 + $n, 300 + $n),
                'philhealth' => sprintf('12-%09d-%d', 100_000_000 + $n, $n % 10), 'pagibig' => sprintf('1234-%04d-%04d', 1000 + $n, 2000 + $n),
                'department_id' => $departments[$department]->ulid, 'position_id' => $positions[$position]->ulid,
                'employment_status' => $i % 6 === 5 ? 'probationary' : 'regular',
                'date_hired' => sprintf('%d-%02d-%02d', 2023 + $i % 3, 1 + ($i * 3) % 12, 1 + ($i * 2) % 27),
                'basic_rate_centavos' => $rate, 'honorarium_rate_centavos' => 0, 'other_rate_centavos' => 0,
                'default_basic_hours_x100' => 8_800, 'payroll_group' => 'SEMI_MONTHLY',
                'bank_name' => 'Demo Savings Bank', 'bank_account' => sprintf('0012-%04d-%04d', 3000 + $n, 4000 + $n),
                'emergency_name' => 'Demo Contact '.$n, 'emergency_relationship' => ['Spouse', 'Parent', 'Sibling'][$i % 3],
                'emergency_phone' => sprintf('0918%07d', 2_000_000 + $n * 6_101),
            ], EmployeeRules::rules(true))->validate();

            $employee = $this->registry->register($input, self::SEED_ACTOR);
            $this->photos->upload($employee, DemoPictures::avatar("{$first} {$surname}"), true);
            $registered[$i] = $employee;
        }

        foreach (self::SEPARATED as $i => $reason) {
            if (isset($registered[$i])) {
                $this->registry->archive($registered[$i], date('Y-m-d', strtotime('-'.(20 + $i).' days')), $reason);
            }
        }
    }

    /** @return list<array{string, string, string, string, string}> PEOPLE, then generated people for the café and mini-mart */
    private static function people(): array
    {
        $people = self::PEOPLE;
        $surnames = self::MORE_SURNAMES;
        for ($k = 0; $k < count(self::MORE_FEMALE) + count(self::MORE_MALE); $k++) {
            $female = $k % 2 === 0;
            $names = $female ? self::MORE_FEMALE : self::MORE_MALE;
            $people[] = [$names[intdiv($k, 2)], $surnames[($k + 5) % count($surnames)], $surnames[$k % count($surnames)],
                $female ? 'female' : 'male', self::MORE_POSITIONS[$k % count(self::MORE_POSITIONS)]];
        }

        return $people;
    }
}
