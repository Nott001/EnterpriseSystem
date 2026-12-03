<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Modules\Identity\Contracts\AccessReviewSource;
use Tests\Support\SignsIn;

uses(SignsIn::class);

// Spec 11 §3.4 (ADR 035 item 17): the snapshot an access review stores for every user.

it('snapshots roles, permission count, MFA, last login, employee link and last role change', function (): void {
    $auditor = $this->makeUser(['AUDITOR', 'EMPLOYEE'], ['username' => 'audit.one']);
    $cashier = $this->makeUser(['CASHIER'], ['username' => 'cash.one']);
    DB::table('iam_user_roles')->where('user_id', $auditor->id)->update(['granted_at' => '2026-11-01 08:00:00']);
    DB::table('iam_user_roles')->where('user_id', $auditor->id)->limit(1)->update(['granted_at' => '2026-11-20 08:00:00']);
    DB::table('iam_users')->where('id', $cashier->id)->update(['last_login_at' => '2026-12-01 01:02:03', 'employee_ulid' => '01KB0EMP000000000000000001']);

    $rows = collect(app(AccessReviewSource::class)->snapshot())->keyBy('username');
    $expectedPermissions = DB::table('iam_role_permissions as rp')->join('iam_roles as r', 'r.id', '=', 'rp.role_id')
        ->whereIn('r.code', ['AUDITOR', 'EMPLOYEE'])->distinct()->count('rp.permission_id');

    expect($rows['audit.one'])->toMatchArray([
        'user_ulid' => $auditor->ulid, 'status' => 'active', 'roles' => ['AUDITOR', 'EMPLOYEE'], 'privileged' => true,
        'permission_count' => $expectedPermissions, 'last_role_change_at' => '2026-11-20T08:00:00Z', 'employee_ulid' => null,
    ])->and($rows['cash.one'])->toMatchArray([
        'roles' => ['CASHIER'], 'privileged' => false, 'mfa_enrolled' => false, 'last_login_at' => '2026-12-01T01:02:03Z',
        'employee_ulid' => '01KB0EMP000000000000000001',
    ]);
});
