<?php

declare(strict_types=1);

namespace Modules\Identity\Privacy;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Application\Privacy\InventoryEntry;
use Modules\Shared\Application\Privacy\PersonalDataProvider;
use Modules\Shared\Application\Privacy\PersonalDataSet;
use Modules\Shared\Application\Privacy\SubjectRef;
use Modules\Shared\Application\Privacy\SubjectRows;

/** The account, sessions and security history Identity holds about one person. */
final readonly class UserPersonalData implements PersonalDataProvider
{
    public function module(): string
    {
        return 'identity';
    }

    public function collect(SubjectRef $subject): PersonalDataSet
    {
        $user = $this->user($subject);
        if ($user === null) {
            return new PersonalDataSet;
        }

        $user = (array) $user;
        $roles = DB::table('iam_user_roles as ur')->join('iam_roles as r', 'r.id', '=', 'ur.role_id')
            ->where('ur.user_id', $user['id'])->orderBy('r.code')->pluck('r.code')->all();
        $account = [
            'id' => $user['ulid'],
            'username' => $user['username'],
            'display_name' => $user['display_name'],
            'profile_picture' => $user['avatar_key'] === null ? null : 'present',
            'email' => $this->email($user['email_enc']),
            'status' => $user['status'],
            'employee_ulid' => $user['employee_ulid'],
            'roles' => $roles,
            'last_login_at' => $user['last_login_at'],
            'created_at' => $user['created_at'],
        ];
        $sessions = DB::table('sessions')->where('user_id', $user['id'])->orderBy('last_activity')
            ->get(['ip_address', 'user_agent', 'last_activity'])
            ->map(static fn (object $s): array => (array) $s)->all();
        $attempts = DB::table('iam_login_attempts')
            ->where('username_hash', hash('sha256', strtolower((string) $user['username'])))
            ->orderBy('attempted_at')->get(['ip', 'succeeded', 'attempted_at'])
            ->map(static fn (object $a): array => (array) $a)->all();
        $mfa = DB::table('iam_mfa')->where('user_id', $user['id'])->first();

        return new PersonalDataSet(
            json: [
                'account' => $account,
                'sessions' => $sessions,
                'login_attempts' => $attempts,
                'mfa' => $mfa === null ? null : ['confirmed_at' => $mfa->confirmed_at],
                'recovery_codes' => DB::table('iam_recovery_codes')->where('user_id', $user['id'])->count(),
            ],
            datasets: [
                'identity' => SubjectRows::from([$account]),
                'sessions' => SubjectRows::from($sessions),
                'login_attempts' => SubjectRows::from($attempts),
            ],
        );
    }

    public function inventory(): array
    {
        return [
            new InventoryEntry('iam_users', 'username', 'internal', 'Signing in', 'Employment contract', 'identity.accounts', ['users.read']),
            new InventoryEntry('iam_users', 'display_name', 'pi', 'Naming the account holder', 'Employment contract', 'identity.accounts', ['users.read']),
            new InventoryEntry('iam_users', 'avatar_key', 'pi', 'Profile picture the account holder chose to show', 'Consent', 'identity.accounts', ['self.profile']),
            new InventoryEntry('iam_users', 'email', 'pi', 'Password reset and security notices', 'Employment contract', 'identity.accounts', ['users.read']),
            new InventoryEntry('iam_users', 'password_hash', 'confidential', 'Authentication', 'Employment contract', 'identity.accounts', []),
            new InventoryEntry('iam_users', 'mfa_secret', 'confidential', 'Two-factor authentication', 'Employment contract', 'identity.accounts', []),
            new InventoryEntry('iam_users', 'employee_ulid', 'internal', 'Links the account to an employee', 'Employment contract', 'identity.accounts', ['users.read']),
            new InventoryEntry('sessions', 'ip_address', 'internal', 'Session security', 'Legitimate interest', 'identity.accounts', ['self.profile']),
            new InventoryEntry('sessions', 'user_agent', 'internal', 'Session security', 'Legitimate interest', 'identity.accounts', ['self.profile']),
            new InventoryEntry('iam_login_attempts', 'ip', 'internal', 'Detecting credential attacks', 'Legal obligation', 'identity.login_attempts', ['ADMIN']),
            new InventoryEntry('iam_recovery_codes', 'code_hash', 'confidential', 'Account recovery', 'Employment contract', 'identity.accounts', []),
        ];
    }

    private function user(SubjectRef $subject): ?object
    {
        if ($subject->userUlid !== null) {
            return DB::table('iam_users')->where('ulid', $subject->userUlid)->first();
        }
        if ($subject->employeeUlid !== null) {
            return DB::table('iam_users')->where('employee_ulid', $subject->employeeUlid)->first();
        }

        return null;
    }

    private function email(?string $payload): ?string
    {
        return is_string($payload) && $payload !== '' ? Crypt::decryptString($payload) : null;
    }
}
