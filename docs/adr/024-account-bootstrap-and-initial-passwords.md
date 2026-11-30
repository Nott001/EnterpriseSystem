# ADR 024 — First Super Admin and initial passwords for new accounts

- **Status:** Accepted (2026-11-30, Spec 05 grilling)

## Context

AUTH-08: no default accounts; the first Super Admin is created by a CLI command with a forced password change and MFA enrollment. Spec 05 §3: a new account's initial password is "set by the admin and shown once" or sent as a reset link (recommended).

## Decision

- **`php artisan iam:create-super-admin`** takes `--username`, `--email` and `--display-name`, prompting for anything missing. It generates a strong one-time password and prints it once, so no password is typed into shell history. The account has `must_change_password` set, and the role requires MFA. The command refuses if 3 Super Admins exist.
- **New accounts (admin UI):** "Send a reset link" is the default. The alternative, "Show a one-time password", generates the password; the admin never chooses it, and it is shown once and never stored in clear. Accounts without an email can only use the generated password. `must_change_password` defaults to yes.
- The employee-link field stays hidden until Spec 07 binds a real `EmployeeLookup`.

## Consequences

- No weak or reused initial passwords, and nothing secret in shell history.
- The e2e test drives the command non-interactively with flags and reads the printed password.
