# ADR 020 — Lockout escalation without a schema change

- **Status:** Accepted (2026-11-30, Spec 05 grilling)
- **Amended by:** ADR 026 item 4 (the threshold of 5 is now the default of `security.lockout_threshold`, 3–10).

## Context

AUTH-04: 5 failures in 15 minutes lock the account for 15 minutes; each repeat doubles the lock, up to 24 hours; admins can unlock; every lockout is audited and alerted. 01b's `iam_users` has `failed_attempts` and `locked_until` but no escalation level.

## Decision

- **Window:** failures for the account in the last 15 minutes are counted from `iam_login_attempts` (`username_hash`, `attempted_at`).
- **Level:** `failed_attempts` counts failures since the last successful login. Each time the window reaches 5, the account locks for 15 min × 2^(lockouts so far), capped at 24 hours, where lockouts so far = floor((failed_attempts − 1) / 5).
- **Reset:** a successful login or an admin unlock sets `failed_attempts` to 0 and clears `locked_until`.
- **While locked**, correct credentials answer 423 `AUTH_LOCKED` with the unlock time; wrong ones get the generic 401 (AUTH-03). Attempts during a lock are recorded but don't extend it.
- **Every lockout** writes an audit event and a `security_alert` log record (ADR 022).

## Consequences

- No deviation from 01b.
- The escalation is computed from data already kept for 90 days.

## Amendment (2026-11-30, Spec 05 security review)

Wrong MFA codes at sign-in and wrong passwords or codes at step-up (`/auth/reauth`) now count as failures in the same window and level as wrong passwords at sign-in (`FailedAttempts`). Before, they were limited only by the per-address rate limit, so an attacker who knew the password could keep guessing the second factor from many addresses. When a code locks the account, the pending sign-in ends; while locked, both endpoints answer 423 `AUTH_LOCKED`. A successful second step or step-up clears the count, like a successful sign-in.
