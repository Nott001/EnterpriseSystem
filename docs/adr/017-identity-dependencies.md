# ADR 017 — Spec 05 dependencies: Sanctum, no Fortify, in-house TOTP, uqr, offline breached-password list

- **Status:** Accepted (2026-11-30, Spec 05 grilling)

## Context

`00` §3 names "Laravel Sanctum (SPA cookie mode) + Laravel Fortify (headless) or equivalent". Spec 05 also needs TOTP (AUTH-05), a QR code drawn in the browser with no third-party service (§3 My Account), and an offline list of the top 100,000 breached or common passwords (AUTH-02).

## Decision

- **`laravel/sanctum` ^4.5** (MIT) for SPA cookie authentication over the database session driver (ADR 004).
- **No Fortify.** Its flows don't fit the spec: it stores recovery codes encrypted (AUTH-05 says hashed), and has no username rules, no 423 lockout response and no TOTP replay protection. The login, MFA, reset and step-up flows are our own Identity application services.
- **TOTP written in-house** in `Modules\Identity\Domain` (RFC 6238: HMAC-SHA1, 30-second steps, 6 digits, ±1 step), tested against the RFC 6238 test vectors. Base32 encoding is in-house too.
- **`uqr` 0.1.3** (MIT, no dependencies) builds the QR matrix in the browser. The page draws it as SVG elements through DOM APIs (no HTML strings), and the module is loaded only by the MFA enrollment view, so the initial bundle budget is unaffected.
- **Breached-password list:** SecLists `Passwords/Common-Credentials/100k-most-used-passwords-NCSC.txt` (MIT). Only entries of 12 to 128 characters are committed, because shorter passwords already fail the length rule; behaviour is identical and the file stays small. Comparison is case-insensitive after Unicode NFKC normalisation. The HIBP online check stays off (AUTH-02 optional).

## Consequences

- Fewer moving parts and no auth package upgrades to track beyond Sanctum.
- We own the security-critical code, so it gets RFC vectors, a replay test and the review in the Spec 05 report.
- `uqr` and the password list are recorded in this ADR for licence tracking (SDLC-03).
