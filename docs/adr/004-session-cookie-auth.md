# ADR 004 — Server-side sessions with same-origin cookies (Sanctum SPA mode)

- **Status:** Accepted (2026-11-30, recorded during Spec 04 from `00-MASTER-PROMPT.md` §3 and `03-security-compliance.md` SESS-01…05); implemented in spec 05

## Context

The SPA and API are served from the same origin. Tokens kept in `localStorage` or readable cookies are exposed to any XSS; long-lived bearer tokens are hard to revoke. The system needs idle and absolute timeouts, revocation of sessions, and CSRF protection.

## Decision

- **Laravel Sanctum in SPA cookie mode** with **server-side database sessions**.
- Cookie `__Host-` prefixed, `Secure`, `HttpOnly`, `SameSite=Lax`, path `/` (SESS-01).
- Session ID regenerated on login, privilege change and MFA completion; invalidated on logout (SESS-02). Idle timeout 15 min (cashier up to 30), absolute 12 h (SESS-03). Users and admins can revoke sessions (SESS-04).
- CSRF on every state-changing request through the `XSRF-TOKEN` cookie and `X-XSRF-TOKEN` header (SESS-05). The frontend API client already sends the header and refreshes the cookie once on 419.
- No tokens in JavaScript-readable storage.

## Consequences

- XSS cannot steal the session cookie; revocation and timeouts are server-side.
- No CORS: the API is same-origin only.
- Spec 05 must add the session driver configuration, the Sanctum CSRF route (`/sanctum/csrf-cookie`), login/MFA/password-reset endpoints and bind `ActorResolver`/`PermissionChecker`; `docs/openapi.yaml` already declares `cookieAuth` (`__Host-session`) and `xsrfHeader`.

## Note (2026-11-30, Spec 05)

Spec 05 §5 names the CSRF endpoint `GET /api/v1/auth/csrf`; it replaces the `/sanctum/csrf-cookie` route mentioned above. The spec wins on endpoints.
