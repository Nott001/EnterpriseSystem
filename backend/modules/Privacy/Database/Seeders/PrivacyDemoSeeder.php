<?php

declare(strict_types=1);

namespace Modules\Privacy\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\DemoActor;
use Modules\Identity\Contracts\UserDirectory;
use Modules\Privacy\Application\Dsars\CloseDsar;
use Modules\Privacy\Application\Dsars\CreateDsar;
use Modules\Privacy\Application\Dsars\UpdateDsar;
use Modules\Privacy\Application\Incidents\IncidentCommands;
use Modules\Privacy\Application\LegalHolds\PlaceHold;
use Modules\Privacy\Application\Retention\RunRetention;
use Modules\Shared\Domain\Clock;
use RuntimeException;

/**
 * Privacy Center data for the staging demo (ADR 039): data subject requests at every stage, a legal hold on a
 * separated employee, three incidents (one a personal data breach with its 72-hour clock running) and a retention
 * dry run, all recorded by the demo DPO through the Privacy services. Photo consents come from the employee photos.
 * Requester names are the demo employees' own; contacts use example.com. Run after EmployeesDemoSeeder and
 * IdentityDemoSeeder. Runs once: it stops if any request exists.
 */
final class PrivacyDemoSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment(DemoActor::ENVIRONMENTS)) {
            throw new RuntimeException('Demo data runs only in local, staging and testing.');
        }
        if (DB::table('prv_dsars')->exists()) {
            return;
        }
        $dpo = app(UserDirectory::class)->ulidForUsername('demo.dpo') ?? throw new RuntimeException('Run IdentityDemoSeeder first (demo.dpo).');
        $people = DB::table('hr_employees')->orderBy('id')->limit(12)->get(['ulid', 'first_name', 'surname', 'status']);
        if ($people->count() < 6) {
            return;
        }

        $create = app(CreateDsar::class);
        $update = app(UpdateDsar::class);
        $close = app(CloseDsar::class);
        $request = function (int $i, string $type) use ($create, $people, $dpo): string {
            $p = $people[$i] ?? throw new RuntimeException("No demo employee {$i}.");

            return $create->handle($type, "{$p->first_name} {$p->surname}", strtolower("{$p->first_name}.request{$i}@example.com"), (string) $p->ulid, null, $dpo);
        };

        // Received, not yet verified.
        $request(0, 'access');
        $request(1, 'correction');
        // Verified and being worked on.
        $verified = $request(2, 'access');
        $update->handle($verified, ['status' => 'verified'], $dpo);
        $working = $request(3, 'correction');
        $update->handle($working, ['status' => 'verified'], $dpo);
        $update->handle($working, ['status' => 'in_progress', 'outcome' => 'HR is checking the new address against the barangay certificate.'], $dpo);
        // Completed and denied.
        $done = $request(4, 'objection');
        $update->handle($done, ['status' => 'verified'], $dpo);
        $update->handle($done, ['status' => 'in_progress', 'outcome' => 'Removed from the optional newsletter list; payroll processing continues under the employment contract.'], $dpo);
        $close->handle($done, $dpo);
        $denied = $request(5, 'erasure');
        $update->handle($denied, ['status' => 'denied', 'legal_basis_note' => 'Payroll records must be kept for the statutory retention period (Labor Code, BIR).'], $dpo);

        $separated = $people->firstWhere('status', 'separated') ?? DB::table('hr_employees')->where('status', 'separated')->first(['ulid']);
        if ($separated !== null) {
            app(PlaceHold::class)->handle('employee', (string) $separated->ulid, 'Pending labor case: keep all records until the case is closed.', $dpo);
        }

        $now = app(Clock::class)->now();
        $incidents = app(IncidentCommands::class);
        $breach = $incidents->record(['title' => 'Payslip emailed to the wrong employee', 'category' => 'privacy', 'severity' => 'high',
            'discovered_at' => $now->modify('-10 hours')->format(DATE_ATOM), 'is_personal_data_breach' => true, 'est_subjects' => 1,
            'reported_by_note' => 'Reported by the recipient', 'systems_affected' => 'Payroll email', 'data_affected' => 'Name, net pay, deductions',
            'containment_actions' => 'Recipient confirmed deletion in writing.'], $dpo);
        $incidents->note($breach, 'Drafted the notice to the NPC; waiting for the DPO\'s sign-off.', $dpo);

        $outage = $incidents->record(['title' => 'Mini-mart terminal offline for two hours', 'category' => 'availability', 'severity' => 'medium',
            'discovered_at' => $now->modify('-6 days')->format(DATE_ATOM), 'systems_affected' => 'POS terminal T04',
            'containment_actions' => 'Switched the router; sales resumed.'], $dpo);
        $incidents->update($outage, ['status' => 'contained', 'reason' => 'Terminal back online'], $dpo, fn () => null);

        $phish = $incidents->record(['title' => 'Phishing email reported by a cashier', 'category' => 'security', 'severity' => 'low',
            'discovered_at' => $now->modify('-20 days')->format(DATE_ATOM), 'systems_affected' => 'Staff email',
            'containment_actions' => 'Sender blocked; no one clicked the link.'], $dpo);
        $incidents->close($phish, ['root_cause' => 'Spoofed sender domain.', 'corrective_actions' => 'Reminder sent to all staff.',
            'lessons_learned' => 'Staff recognised the email; keep the quarterly reminder.'], $dpo);

        app(RunRetention::class)->run(dryRun: true);
    }
}
