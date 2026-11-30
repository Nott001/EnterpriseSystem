# ADR 018 — Login flow order and restricted sessions

- **Status:** Accepted (2026-11-30, Spec 05 grilling)

## Context

Spec 05 §3 lists MFA verification and forced enrollment before the forced password change, while its e2e scenario (§7) runs login → forced password change → MFA enrollment.

## Decision

After a correct password the server works through these steps, in order, and `POST /auth/login` answers with the first one that applies:

1. **`mfa_required`** — MFA is enrolled: verify a TOTP or recovery code (`POST /auth/mfa/verify`).
2. **`password_change_required`** — `must_change_password` is set.
3. **`mfa_enrollment_required`** — the user holds a role with `requires_mfa` and has no confirmed MFA.
4. **`ok`**.

Until step 4, the session is *restricted*. Before MFA verification it is a pending login that is not authenticated at all. Afterwards it is authenticated but limited to `/auth/me`, `/auth/logout` and the endpoints of the current step (`/me/password` for step 2; `/me/mfa/setup` and `/me/mfa/confirm` for step 3). Every other API call answers 403 with `AUTH_MFA_REQUIRED` or `PASSWORD_CHANGE_REQUIRED`. The session ID is regenerated after the password and after MFA verification (SESS-02).

## Consequences

- Satisfies both the spec text and its e2e scenario.
- Identity is fully proven (MFA first) before a password can be changed.
