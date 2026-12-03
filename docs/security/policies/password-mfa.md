# Password and MFA Policy

| | |
|---|---|
| Owner | {{SECURITY_OWNER}} |
| Approved by | {{APPROVER_NAME}} |
| Version | {{VERSION}} |
| Effective | {{EFFECTIVE_DATE}} |
| Review | {{REVIEW_CYCLE}} |
| Scope | All user credentials, MFA and session authentication |

> Template for management review. Not legal advice. Aligns with NIST 800-63B and **AUTH-01–08**, **SESS-01–05**.

## 1. Passwords

- Hashed with **Argon2id**, tuned so hashing takes about 250 ms (AUTH-01). Passwords are never logged or emailed.
- Length **12–128 characters**, all Unicode allowed, **no composition rules** (AUTH-02).
- Blocked: the top 100,000 breached/common passwords and any password containing the username, email or name.
- The optional HIBP k-anonymity check is **off by default**; enabling it is a documented change (AUTH-02).
- Initial passwords are one-time and must be changed at first sign-in (AUTH-08). No default accounts.
- Password reset tokens are single-use, hashed, expire in 60 minutes, and revoke all sessions (AUTH-06).

## 2. Multi-factor authentication

- **TOTP (RFC 6238)** is required for Super Admin, Administrator, IT Admin, HR, Payroll Officer, Payroll Approver,
  Auditor and DPO; optional for other roles (AUTH-05).
- Ten single-use recovery codes, stored hashed; MFA secrets encrypted at rest (CRY-03).
- MFA enrolment and reset are audited and alerted. A lost device is reset through a verified identity check.
- Users must not share codes or secrets or store them in plain text.

## 3. Sessions and re-authentication

- Server-side sessions; `__Host-` cookie with `Secure`, `HttpOnly`, `SameSite=Lax` (SESS-01).
- Session ID regenerated on login, privilege change and MFA completion; invalidated server-side on logout
  (SESS-02).
- Idle timeout 15 minutes (Cashier configurable to 30), absolute timeout 12 hours (SESS-03).
- Users can list and revoke sessions; admins can revoke any session; password change revokes the others (SESS-04).
- Step-up re-auth is valid for 10 minutes before sensitive actions (AUTH-07).

## 4. Lockout and monitoring

- Five failures in 15 minutes locks the account for 15 minutes; repeats double up to 24 hours; admin unlock
  (AUTH-04).
- Every lockout is audited and alerted (LOG-03, LOG-05). Login messages are generic and timing is equal whether or
  not the account exists (AUTH-03).

## 5. User responsibilities

- Use a unique password, never reuse a work password elsewhere, never share credentials.
- Protect the authenticator device and recovery codes; report loss or suspected compromise immediately.
- Do not approve an MFA prompt or re-auth you did not initiate.

## 6. Review

Review this policy annually and whenever authentication technology or NIST guidance changes.
