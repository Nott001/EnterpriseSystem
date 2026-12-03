# ADR 040 — OmniProduct name, remembered devices, POS employee link, sales charts, "view as" and the privacy notice

- **Status:** Accepted (2026-12-04). Items 1–6 were decided with the owner in a grilling round; the owner answered
  "yes" to each recommendation and added that the logo should take the theme's colour. Items 7–8 were added at the
  owner's request during the build.
- **Branch:** `feat/omniproduct-polish`

## Context

The product is live at omniproduct.xyz but was still called "ERP-lite". The owner also asked for a logo, a way to
skip the MFA code on a trusted browser, a fix so that accounts with no employee cannot run a POS terminal, charts
on the dashboard, a clearer header, a way for an admin to see a user's point of view, a real privacy notice, and an
image upload when creating a product.

## Decisions

1. **Name and logo.** Users see the name **OmniProduct** (`APP_NAME` / `VITE_APP_NAME` defaults, ADR 016): in the
   browser title, the shell, the login page, emails and the authenticator label. Infrastructure identifiers stay
   `erp-lite` (Terraform tags, the state bucket, the npm package name): renaming them would replace AWS resources.
   The owner's `omni.jpg` (black wordmark on white) became a transparent `frontend/public/brand/omniproduct-logo.png`.
   It is drawn as a CSS mask filled with `--text-strong` (`--primary-text` on the login page), so it follows the
   light and dark themes and forced colours. Where the wordmark does not fit (the 64 px icon rail and phones under
   400 px), the ✦ star mark shows instead. The favicon is the star.
2. **Remember this device (deviation from spec 05 §6, "No remember me").** The MFA step has a "Remember this device
   for 30 days" checkbox. On success the server stores the SHA-256 of a random 256-bit token in the new table
   `iam_trusted_devices` and sets the `__Host-trusted_device` cookie: HttpOnly, Secure, SameSite=Strict, host-only,
   encrypted by the cookie middleware. A sign-in from that browser still checks the password; the code step is
   skipped only for the user the token belongs to, while the token is unexpired. Trusted devices are revoked
   whenever all the user's sessions are ended (password change or reset, disable, forced reset, "sign out
   everywhere", MFA reset) and whenever MFA is removed. At most 10 per user; expired rows are purged by `iam:purge`.
   Audited as `auth.device_trusted` and `auth.mfa_trusted_device`.
3. **POS terminals need a linked employee.** The terminal user picker lists only active accounts linked to an
   employee, and `PUT /catalog/terminals/{id}/users` refuses the others. The same rule covers cashiers and supervisors.
   `CatalogReader::isAssigned` and `terminalsForUser` answer "not assigned" for an unlinked account. This covers old
   assignments and accounts unlinked later: the rows stay, but they stop working. The POS answers
   `403 POS_EMPLOYEE_NOT_LINKED`, and `GET /pos/context` carries `employee_linked`. The demo seeders now register the
   employees first and link the demo POS accounts to them (`IdentityDemoLinksSeeder`).
4. **Dashboard charts.** The new `sales_month` widget (permission `reports.sales`, terminal scope, 60 s cache) has:
   net sales per day this month as a bar chart; the month to date against the same days last month; the top five
   products' share plus "Other" as a donut; and the split by payment method as a donut. The charts are
   dependency-free SVG. Each donut has a legend with every value, so the chart is never the only place a number
   appears. The widget spans the full dashboard row.
5. **Header separation.** The top bar and brand cell sit on a solid `--surface` with a `--border-strong` bottom edge
   and a soft shadow, which deepens once the page scrolls. The sidebar gets a matching right border.
6. **"View as".** The new permission `users.view_as` is granted to SUPER_ADMIN and ADMIN. The employee list shows a
   "View as" button for each employee with an active linked account. Starting it (`POST /users/{id}/view-as`)
   switches the session's identity and permission checks to that user for 30 minutes. The guard user and the audit
   actor stay the admin.
   - **Read-only:** `EnforceViewAs` refuses every write except `DELETE /auth/view-as`, sign-out and choosing a POS
     terminal, so the admin can see the cashier's screen.
   - **Hidden:** files, exports and the user's own security data are refused, and My Account shows only the profile.
   - **Masked:** contact details, address, birth date, civil status, dependents, government IDs, bank details and
     pay rates are masked in every JSON answer, and payroll amounts are blanked.
   - **Refused targets:** yourself, disabled accounts, and anyone holding a privileged role, `users.manage` or
     `users.view_as`.
   - **No privacy acknowledgment** is recorded or required while viewing.
   - A fixed bottom bar says "Viewing as … (read-only)" with "Return to my account".
   - Start and end are audited as `user.view_as_started` and `user.view_as_ended`.
7. **Privacy notice.** A standard notice under the Data Privacy Act (RA 10173) lives in
   `backend/modules/Settings/Resources/privacy-notice.md`. It covers the controller and DPO contact, the data
   collected, purposes and lawful bases, sharing, transfer to Singapore, retention, security, the eight data subject
   rights and the cookies. `PrivacyNoticeSeeder` publishes it as version 1 only when no notice exists and a Super
   Admin can be named as the publisher, so a real deploy publishes it once. Later versions come from Settings. Every
   user acknowledges it at their next sign-in (DATA-02). The DPO address `privacy@omniproduct.xyz` is a placeholder
   the owner should confirm.
8. **Image at product creation.** The "New product" form has an optional image field (JPEG, PNG or WebP, up to 5 MB).
   The product is created first and the image is uploaded right after through the existing endpoint. If the upload
   fails, the product still exists and a warning toast says so.

## Consequences

- One new table (`iam_trusted_devices`, grants in `infra/db/grants.sql`) and one new permission (29 in all).
- The demo dataset registers employees before the catalog. The staging test uses 8 employees.
- Existing preview accounts that sell on a POS must be linked to an employee before they can use a terminal. Running
  `DemoSeeder` again links the demo accounts.
- "View as" adds one query per request while it is active (loading the viewed user).
