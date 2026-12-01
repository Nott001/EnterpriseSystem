# ADR 025 — Spec 05 plan and build decisions

- **Status:** Accepted (2026-11-30). Items 1–4 were approved with the Spec 05 plan; items 5–8 were reported after waves 2 and 3 and accepted.
- **Amended by:** ADR 026 item 16 (item 8 ends: `/` is the dashboard).

## Context

The Spec 05 plan raised four questions the spec does not settle, and building it raised four more. This records the answers in one place.

## Decision

1. **`make e2e` resets `erp_dev`** (`make fresh`), then creates `e2e.root` with `iam:create-super-admin` and writes its one-time password to `frontend/e2e/.auth/root.json` (gitignored). Without the reset, the limit of three Super Admins would block the scenario after three runs. `erp_dev` holds only synthetic data.
2. **`GET /me/security-activity`** lists the user's recent sign-in, password and MFA events through a read-only `AuditTrailQuery` contract in the Audit module. It matches events where the user is the actor or the subject, and shows only action, outcome, time and IP.
3. **Four extra error codes:** `EMAIL_TAKEN`, `RESET_TOKEN_INVALID`, `MFA_ALREADY_ENROLLED`, `MFA_NOT_ENROLLED`.
4. **A role change deletes the target user's sessions**, so they sign in again (SESS-02 "privilege change"). Laravel cannot regenerate another user's session in place.
5. **Changing a privileged account** (edit, disable, enable, reset MFA, force a password reset) needs the Super Admin role, so an IT Admin cannot take over an Administrator's account.
6. **Disabling an employee's account (OPS-03) ignores the Super Admin minimum.** A leaver is disabled even if they were the last active Super Admin; `iam:create-super-admin` can create a new one.
7. **A wrong code during MFA setup answers 422**, not 401, so the browser does not treat it as a sign-out.
8. **`/` (Welcome) stays public** until a dashboard spec replaces it. Every other page needs a sign-in.

## Consequences

- Running `make e2e` wipes local data in `erp_dev`; `make fresh` and `make admin` rebuild it.
- Every count of active Super Admins, from the API or the CLI, takes the same MySQL named lock.
- Users must sign in again after their roles change.
