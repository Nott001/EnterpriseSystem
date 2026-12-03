# ADR 041 — User page: linked employee, one-time password reset and "view as"

- **Status:** Accepted (2026-12-04). The owner asked for all three after testing ADR 040.
- **Branch:** `feat/user-admin-tools`

## Context

After ADR 040 item 3, a POS account must be linked to an employee, but an existing account could only be linked
through the API: the screens linked an employee only when an account was created. Demo accounts have random
passwords and `@example.com` addresses, so "Force password reset" (which emails a link) could not get an admin into
one, least of all on the preview, where email is still in the sandbox. "View as" was only on the employee list.

## Decisions

1. **Linked employee card.** The user page (`/admin/users/{id}`) has a "Linked employee" card for `users.manage`
   with `employees.read_directory`. It reuses the create form's picker in an edit mode: search, choose an employee or
   "No employee", and give a reason whenever the link changes, including its removal. It sends the existing
   `PATCH /users/{id}` with `employee_id`, `reason` and `If-Match`. Your own account has no card; the server already
   refuses that change (ADR 034 item 2).
2. **Reset with a one-time password.** `POST /users/{id}/one-time-password` (`users.manage` and a recent
   re-authentication) sets a generated password, sets "must change password", ends the user's sessions, trusted
   devices and open reset links, and returns the password once in `meta.one_time_password` with
   `Cache-Control: no-store`. It is refused for your own account and, without `users.grant_privileged`, for a
   privileged account. Audited as `user.password_reset_one_time` without the password. The page shows it in the same
   "shown once" dialog as on creation.
3. **"View as" on the user page.** With `users.view_as`, an active account other than your own shows a "View as"
   button in the page header. The server rules of ADR 040 item 6 are unchanged; a privileged target is refused with
   its message.

## Consequences

- One new route and audit action. The runbook's demo-account advice now points at the one-time password reset.
- The Users list has no "View as" button; open the user first.
