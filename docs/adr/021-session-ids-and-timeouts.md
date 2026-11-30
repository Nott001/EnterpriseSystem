# ADR 021 — Public session IDs and session timeout settings

- **Status:** Accepted (2026-11-30, Spec 05 grilling)
- **Amended by:** ADR 026 item 4 (the timeout keys moved from group `session` to group `security`).

## Context

SESS-03 and SESS-04: idle timeout 15 minutes (cashiers configurable up to 30), absolute timeout 12 hours, bounds set in Settings (idle 5–30 min, absolute 1–12 h). Users list and revoke their sessions. The `sessions.id` value is the session cookie's secret.

## Decision

- **Public session IDs:** the session list and `/me/sessions/{id}` use `sha256(session id)` as the public identifier. The raw ID never leaves the server.
- **Timeouts** are enforced by an Identity middleware that reads the Clock, so tests can freeze time. The session stores its creation and last-activity times.
- **Settings keys**, seeded with defaults; the Settings UI comes in Spec 06:

  | Key | Default | Bounds |
  |---|---|---|
  | `session.idle_minutes` | 15 | 5–30 |
  | `session.cashier_idle_minutes` | 15 | 5–30 (applies when the user holds the Cashier role) |
  | `session.absolute_hours` | 12 | 1–12 |

- An expired session is deleted server-side and answers 401 `SESSION_EXPIRED`; the SPA shows the 419-style "Your session expired" page.

## Consequences

- Leaking the session list can't hijack a session.
- Time-travel tests run with the frozen Clock (Spec 05 §7).
