# ADR 043 — Self-service profile: display name and profile picture

- **Status:** Accepted (2026-12-04, owner request: "there's no option to edit a user's profile by the user … make that
  option available", including the profile picture)
- **Amends:** spec 05 §3 (My Account showed the profile read-only: "Ask an administrator if your name or email needs
  to change").

## Context

My Account showed the username, display name and email read-only. Only an administrator could change them, and
accounts had no picture: the header and the account page showed initials. Employees already have an HR photo
(ADR 028 item 9), but it belongs to the employee record, needs consent recorded by HR, and not every account is
linked to an employee.

## Decision

1. **Account holders change their own display name** with `PATCH /me/profile` (`self.profile`, `If-Match` from
   `GET /me/profile`, 1–100 characters, trimmed). Audited as `user.profile_updated`; the name is PI, so the audit
   trail shows only that it changed.
2. **Username and email stay with administrators.** A self-service email change could redirect password-reset
   links to an attacker's address after a session is stolen. A safe version needs a confirmation link sent to the
   new address, and email delivery is not yet working (SES sandbox).
3. **Account holders upload their own profile picture**: `POST /me/avatar` (multipart `image`, JPEG, PNG or WebP,
   at most 5 MB, `throttle:uploads`), `DELETE /me/avatar`, and `GET /me/avatar?size=96|256`. The upload is decoded
   and re-encoded to 96 and 256 px WebP through the shared `ImageReencoder`, so metadata (GPS, camera) and anything
   appended is dropped and the original is not kept (VAL-05). Objects live privately on the s3 disk at
   `media/avatars/<32 hex>-<size>.webp`; the API serves them with `nosniff` and `Cache-Control: private`. Old objects
   are deleted after the commit. Audited as `user.avatar_changed` and `user.avatar_removed`.
4. **It is separate from the HR employee photo.** The picture is the account holder's own choice, shown on their
   account and in the header only. Lawful basis is consent: the person uploads it themselves and can remove it at
   any time. The HR photo is unchanged.
5. **Privacy.** `iam_users.avatar_key` is in the personal-data inventory (PI, consent, `identity.accounts`). A data
   subject request export says whether a picture is on file. The account anonymiser deletes the picture objects and
   clears the key.
6. **"View as".** `GET /me/profile` and `GET /me/avatar` are refused while an administrator views as someone (they
   would answer for the administrator), writes already are, and the header shows initials then. The frontend
   session now keeps `viewing_as` from `/auth/me`: it was dropped, so the view-as banner and the read-only account
   page never appeared (the server still refused every change).

## Consequences

- One nullable column on `iam_users`; no backfill.
- Administrators still cannot see or remove a user's picture from the user page. If misuse becomes a concern, add
  removal to user administration with a reason.
- Pictures are not yet shown anywhere else (user lists, audit trail, POS).
