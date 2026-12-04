<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Audit\Contracts\AuditLogger;
use Modules\Audit\Contracts\AuditOutcome;
use Modules\Privacy\Tests\Support\FakePrivacyNotices;
use Modules\Reporting\Application\ShowDashboard;
use Modules\Reporting\Contracts\DashboardWidget;
use Modules\Reporting\Contracts\DashboardWidgetRegistry;
use Tests\Support\SignsIn;

uses(SignsIn::class);

beforeEach(function (): void {
    FakePrivacyNotices::bind();
    config(['app.version' => '6.0.0-test']);
});

it('an Administrator gets security, system and the Spec 11 widgets', function (): void {
    $auditor = $this->signInAs(['ADMIN']);

    $response = $this->getJson('/api/v1/dashboard')->assertOk();

    expect(array_column($response->json('data'), 'key'))->toBe(['security', 'system', 'today_sales', 'sales_month', 'top_products', 'payroll_status', 'headcount', 'pending_actions'])
        ->and($response->json('data.0.data'))->toBe([
            'mfa_enrolled' => false,
            'mfa_required' => true,
            'previous_login_at' => null,
            'previous_login_ip' => null,
            'active_sessions' => 0,
        ])
        ->and($response->json('data.1.data'))->toBe(['app_version' => '6.0.0-test', 'audit_last_verified' => null, 'failed_jobs' => 0]);

    expect($auditor->ulid)->toBeString();
});

it('an HR Officer gets security, headcount and pending actions', function (): void {
    $this->signInAs(['HR']);

    expect(array_column($this->getJson('/api/v1/dashboard')->assertOk()->json('data'), 'key'))->toBe(['security', 'headcount', 'pending_actions']);
});

it('a Cashier gets 403, and so does an Employee', function (string $role): void {
    $this->signInAs([$role]);

    $this->getJson('/api/v1/dashboard')->assertForbidden()->assertJsonPath('code', 'FORBIDDEN');
})->with(['CASHIER', 'EMPLOYEE']);

it('a privacy-only role gets its account security and pending actions (Spec 12, ADR 037 item 24)', function (): void {
    $this->signInAs(['TEST_DPO']);

    expect(array_column($this->getJson('/api/v1/dashboard')->assertOk()->json('data'), 'key'))->toBe(['security', 'pending_actions']);
});

it('needs a sign-in', function (): void {
    $this->getJson('/api/v1/dashboard')->assertUnauthorized();
});

it('the system widget reports the last verification and the failed jobs', function (): void {
    app(AuditLogger::class)->record('audit.verified', after: ['valid' => false, 'checked' => 12], outcome: AuditOutcome::Failed);
    DB::table('failed_jobs')->insert([
        'uuid' => '0b9c7c7e-2a51-4f43-9d55-9f1c8a3e0001', 'connection' => 'database', 'queue' => 'default',
        'payload' => '{}', 'exception' => 'Synthetic failure', 'failed_at' => '2026-11-30 00:00:00',
    ]);
    $this->signInAs(['SUPER_ADMIN']);

    $system = collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data'))->firstWhere('key', 'system')['data'];

    expect($system['failed_jobs'])->toBe(1)
        ->and($system['audit_last_verified']['valid'])->toBeFalse()
        ->and($system['audit_last_verified']['checked'])->toBe(12)
        ->and($system['audit_last_verified']['at'])->toMatch('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/');
});

it('widget data is cached for 60 s per user', function (): void {
    $calls = 0;
    app(DashboardWidgetRegistry::class)->register(new class($calls) implements DashboardWidget
    {
        public function __construct(private int &$calls) {}

        public function key(): string
        {
            return 'counter';
        }

        public function permission(): string
        {
            return 'dashboard.view';
        }

        public function data(string $userUlid): array
        {
            return ['calls' => ++$this->calls];
        }
    });
    $user = $this->signInAs(['HR']);
    $counter = fn (): int => collect($this->getJson('/api/v1/dashboard')->assertOk()->json('data'))->firstWhere('key', 'counter')['data']['calls'];

    expect($counter())->toBe(1)
        ->and(Cache::get("dashboard:{$user->ulid}:counter"))->toBe(['calls' => 1]);
    $this->travel(59)->seconds();
    expect($counter())->toBe(1);
    $this->travel(2)->seconds();
    expect($counter())->toBe(2);

    // Another user has their own entry.
    $other = $this->makeUser(['HR']);
    $data = app(ShowDashboard::class)($other->ulid, ['dashboard.view']);
    expect(collect($data)->firstWhere('key', 'counter')['data'])->toBe(['calls' => 3])
        ->and(Cache::get("dashboard:{$other->ulid}:counter"))->toBe(['calls' => 3]);
});

it('refuses a second widget with the same key', function (): void {
    $widget = new class implements DashboardWidget
    {
        public function key(): string
        {
            return 'security';
        }

        public function permission(): string
        {
            return 'self.profile';
        }

        public function data(string $userUlid): array
        {
            return [];
        }
    };

    expect(fn () => app(DashboardWidgetRegistry::class)->register($widget))->toThrow(LogicException::class);
});
