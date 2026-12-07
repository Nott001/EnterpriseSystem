# Changelog

All notable changes to OmniProduct (formerly ERP-lite). The format follows [Keep a Changelog](https://keepachangelog.com/en/1.1.0/);
versions follow [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

### Changed — Accounting sees sales reports (ADR 047)

- **The Accounting role can open sales reports for every terminal**, with `reports.sales` and `reports.sales_all`.

### Fixed — monthly pay runs came up empty

- **New pay run now pre-selects the current period.** It used to pre-select the first open period of the year
  (January), so a monthly run made in December covered January and left out everyone hired after it. The default is
  now the open period containing today, else the latest one that has started.
- **Empty results explain themselves.** Creating a run with no employees, or "Add new employees" finding nobody, now
  says the run takes only its own payroll group's employees hired on or before the period's end (ADR 034 item 14).

### Fixed — product pictures missing in the POS and terminal preview

- **Tiles show each product's current picture.** A published layout froze "has a picture" at publish time, so pictures
  added later (including every demo photo, which the demo data adds after publishing) never showed in the register or
  the terminal preview. Published snapshots now take that flag from the product as it is now; prices and names stay as
  published. The register's layout ETag changes with it, so open tills pick the pictures up.

### Fixed — saves failing with "changed by someone else" on preview

- **Edits that send `If-Match` no longer fail with 412 behind Cloudflare.** Cloudflare compresses API responses and
  rewrites the strong `ETag` header to a weak `W/"…"` tag, which the server's strong comparison rejects. Linking an
  employee to a user account was the reported case; the same applied to every ETag-guarded save. The API client now
  takes the tag from the body's `meta.etag`, which no CDN rewrites, and drops a `W/` prefix when only the header has one.

### Changed — terminal preview replaces the cashier view (ADR 046)

- **Each terminal row has a "Preview" action.** It opens a read-only preview of the terminal's published layouts,
  including their pages, tiles, theme colour and logo, with `catalog.read`. A layout picker switches between
  published layouts.
- **The v0.4.0 "Cashier view" action is removed.** Previewing a terminal no longer starts "view as", needs a cashier
  account, opens a shift, or binds the register to the terminal. "View as" again always returns to the dashboard.

### Removed — the Company settings page (ADR 044)

- **Settings no longer has a Company tab.** The company is OmniProduct, so its legal name, contacts, receipt
  header and footer, and logo are no longer edited in the app. Settings opens on Regional, and the navigation
  entry points there. Company values stay in the settings store because receipts and payslips print them.

### Changed — fewer roles (ADR 042)

- **Six roles instead of eleven:** Super Admin, Administrator, HR Officer, Accounting, Cashier and Employee.
- **Accounting** replaces Payroll Officer and Payroll Approver. It prepares, approves and releases pay runs. Nobody
  approves a run they prepared or edited, so payroll still needs two people.
- **Administrator** also does what the IT Admin, Auditor and Data Protection Officer roles did: user management,
  the audit trail, privacy operations and payroll reports. Administrators now authorize voids, refunds and cash
  variances at the terminals they are assigned to.
- **Store Supervisor is removed.** Existing supervisors become cashiers; a Super Admin makes the ones who should
  keep authorizing administrators.
- A migration moves existing accounts to the new roles and drops the old ones. It cannot be rolled back.
- **The pay run page hides Approve, Reject and Release from whoever prepared, submitted or edited the run.** The
  server already refused them; a single pay run response now says so in `may_decide`.

### Added — your own profile (ADR 043)

- **Change your display name** on My account → Profile.
- **Upload a profile picture** (JPEG, PNG or WebP, up to 5 MB), or remove it. It shows on your account page and in
  the top bar. The picture is re-encoded without its metadata and stored privately. It is separate from the HR
  employee photo.
- Username and email are still changed by an administrator.

### Changed

- **Employee searches list matches as you type.** The employee picker on the create-user form and the account page,
  and the employee search in the new-loan dialog, now show active employees as soon as a name or employee number is
  typed. Choosing a match sets the linked employee; the native select remains for keyboard and screen-reader use.
- **The header is one solid bar.** The logo cell and the top bar share one surface, with a hairline edge underneath
  and no divider beside the logo, so the bar stands apart from the page. A soft shadow appears once the page
  scrolls.
- **The dashboard fills its rows.** Cards wrap from a minimum width and grow to fill each row, so no row ends in an
  empty gap: Security, System and Today's sales sit side by side on desktops and tablets in landscape. Cards in a row
  share its height, with their report links lined up at the bottom. A wide card shows its figures side by side
  instead of in one thin column. The order on screen is still the reading and keyboard order.
- **The sidebar shares the page background**, so only the header separates navigation from content, and thin rules
  divide its sections. The phone menu keeps its own tinted panel, where muted labels keep 4.5:1 contrast.
- **The sign-in page puts the frontpage photo on the left**, keeps its form card, and does not repeat the logo.
  The header wordmark is the only logo, and the empty navigation rail and menu button are hidden.
- **POS "profiles" are now called "layouts"** everywhere users see them: the menu, the layout list and builder,
  terminals, products, discounts, the POS screen, sales reports and server messages. API paths, data and audit
  action codes keep the name `profile`.

### Added — user page tools (ADR 041)

- **Linked employee on the user page.** Link an existing account to an employee, or remove the link, with a reason.
- **Reset with a one-time password.** An administrator gets a new password to hand over in person, shown once; the
  user must change it at the next sign-in. Works for accounts whose email cannot receive a reset link.
- **"View as" on the user page**, next to "Back to users".

### Fixed

- **Page titles sit consistently below the header.** The content area had almost no top padding, and a title row
  without an action button was shorter than one with buttons, so titles such as Dashboard, Rule sets and My
  payslips sat too high. Every page now has the same top spacing and title row height.
- **The brand link is a 44px touch target on guest pages**, where only the star mark shows. It was 28px wide and
  failed the touch-target baseline during first sign-in.
- **My account no longer crashes Firefox during the accessibility scan.** Its sections are named with
  `aria-label` instead of `aria-labelledby`, the pattern that crashes Firefox's accessibility engine.
- **"View as" shows its banner again.** The app dropped the view-as flag when it loaded the session, so the "Viewing
  as … (read-only)" bar and the read-only account page never appeared. The server still refused every change.
- **"Waiting for your approval" counts only runs you may approve.** The dashboard's Payroll card and the "Pay runs
  waiting for your approval" pending action counted every submitted run, including runs the viewer prepared,
  submitted or edited, which they may not approve (ADR 042). Those runs are now left out.
- **The sidebar follows the page you are on.** It marked only the page shown when the menu was built, so the first
  section stayed highlighted after moving elsewhere. It now moves with every navigation and marks the section of a
  sub-page (a user's page marks Users).
- **"View as" no longer shows the privacy acknowledgment.** The page skipped the server's rule and asked the
  admin to acknowledge for the viewed user; agreeing then failed with "no permission" because view-as is read-only.
- **Demo data runs again after ADR 040.** `CatalogDemoExtrasSeeder` leaves accounts that are not linked to an
  employee off the demo terminals instead of failing, so `DemoSeeder` can be repeated on the preview.

### Added — OmniProduct polish (ADR 040)

- **OmniProduct name and logo.** The app is now called OmniProduct everywhere users see it. The new wordmark
  follows the light and dark themes (a CSS mask), the ✦ star appears on the icon rail and very narrow phones, and
  the favicon is new.
- **Remember this device.** A checkbox on the authentication code step skips the code for 30 days on that browser
  (the password is still required). It is revoked on a password change or reset, MFA reset, disable and "sign out
  everywhere". New table: `iam_trusted_devices`.
- **Dashboard charts.** The "Sales this month" widget shows net sales per day, the change against last month, the
  top products' share and the payment-method split.
- **View as.** Admins (`users.view_as`) can see the app as a non-privileged user from the employee list. The view
  is read-only, lasts at most 30 minutes, masks personal data and pay amounts, and is audited.
- **Privacy notice.** A full Data Privacy Act notice is published as version 1 once a Super Admin exists.
- **Product image at creation.** The "New product" form takes an optional image.

### Changed

- Only accounts linked to an employee can be assigned to, or operate, a POS terminal. The demo accounts are now
  linked to demo employees.
- The header has a solid surface, a visible bottom border and a shadow that deepens on scroll. The sidebar has a
  right border.

### Added — Spec 12: Privacy and compliance operations

- **Privacy Center** at `/privacy/center` (Administration): requests, retention, legal holds, consents,
  acknowledgments and incidents. The Auditor sees incidents only, read-only. The public notice stays at `/privacy`.
- **Data subject requests:** register with a working-day due date, identity verification, attachments, an encrypted
  ZIP access bundle through the export pipeline (passphrase shown once), erasure with erase, block or legal-hold
  outcomes, and close. Requester details are encrypted.
- **Retention:** editable schedules with statutory floors, a nightly job and dry run, legal holds, and a disposal
  log. The audit retention archive writes under `audit/retention/`.
- **Consents and acknowledgments:** photo consent records; removing a photo withdraws the consent. A report of who
  acknowledged each notice version.
- **Incidents:** register with the 72-hour NPC clock, reminders at 24, 48 and 66 hours and when overdue, and
  pending actions on the dashboard (the DPO now has `dashboard.view`).
- **Compliance:** `compliance:controls-matrix` builds `docs/security/controls-matrix.md` from `control:<ID>` test
  groups and `docs/security/manual-evidence.yaml`; CI fails on a gap or a stale file. Policies, ROPA, PIA template,
  ASVS checklist and privacy runbooks.

### Fixed

- Deploys create the `app_retention` database user that Spec 12 added; its password is `app/DB_RETENTION_PASSWORD`
  in SSM (Terraform). Without it the first deploy failed with MySQL error 1410.
- The POS builder's product picker shows only the latest search; a slow first load no longer overwrites it (the cause
  of the flaky `pos-admin.spec.js:86`).

### Added — More demo data and product photos (ADR 039)

- 75 product photos (CC0 or public domain, credited in `backend/database/demo-photos/CREDITS.md`) for every demo SKU.
- Filipino Kitchen, Café and Mini-mart profiles on four terminals, with modifiers, a bundle, card and e-wallet payments,
  and two more discount types.
- 15 demo accounts, 60 employees (four separated), 60 days of trading with discounts, voids, refunds and paid-outs, loans,
  ten released pay runs and one awaiting approval, Privacy Center records, company details with a logo, and an access
  review in progress.

### Added — Staging demo data (ADR 038)

- `php artisan db:seed --class=DemoSeeder --force`, for local and staging only, loads:
  - demo accounts;
  - drawn pictures for the demo catalog, and the demo cashiers on its terminals;
  - 24 employees with avatars;
  - 30 days of POS trading on two terminals;
  - the October and November 2026 pay runs, released.
- Everything goes through the application services, and every part runs only once. The new `DemoActor` Identity contract lets a seeder act as a demo account from the console; it refuses production.

### Added — Spec 13: AWS deployment (built, not applied)

- **Terraform** (`infra/terraform`) for a disposable, synthetic-data preview in Singapore: network, host, MySQL 8.4,
  buckets, CloudFront, IAM, monitoring and budgets, with mocked-provider tests.
- **Host:** idempotent provisioning for Amazon Linux 2023 and release scripts with health check, atomic switch,
  rollback and five kept releases. The application has its own short-lived AWS role and no access to instance
  metadata or to migrator and master passwords.
- **Pipeline:** `deploy.yml` (signed `v*` tag on `main`, green CI, approval, OIDC, smoke test, rollback),
  `terraform-plan.yml`, and the CI jobs Infrastructure and ZAP baseline (`make ci-infra`, `ci-host`, `ci-zap`).
- **Audit:** `audit:export` writes each finished UTC day to the backups disk with a SHA-256 manifest (LOG-02).
  `audit:verify` and `audit:export` run daily and raise `AUDIT_CHAIN_INVALID` and `AUDIT_EXPORT_FAILED`.
- **Backups:** daily database dump and monthly RDS snapshot.
- **Runbooks:** first apply, deploy, rollback, restore and drill log, key rotation, server access, stop and destroy,
  Argon2id tuning.

### Added — Spec 11: Reports and dashboard

- **Projections** (`rpt_` tables) for sales by day, product, page, discount and payment; released pay entries; and daily headcount. Queued listeners feed them after commit, exactly once per event. Business days are Asia/Manila; a void reverses its sale's own day and a refund counts on the refund's day.
- **`reporting:rebuild`** (replays any range from the source modules), **`reporting:reconcile`** (nightly; a mismatch is logged and audited) and **`reporting:headcount-snapshot`**.
- **Sales reports** (`/reports/sales`): daily, products, pages, profiles, cashiers, terminals, transactions, discounts and discounted lines, payments and payment references, voids and refunds with who authorised them, X and Z readings, and a weekday × hour heatmap. A Supervisor sees only their assigned terminals.
- **Employee reports** (`/reports/employees`): headcount by department with hires, separations and a daily chart; the employee list.
- **Payroll reports** (`/reports/payroll`): released runs, a run's register, an employee's pay history, monthly remittances (government IDs masked) and year-to-date totals for BIR 2316 preparation.
- **Shared report frame:** date presets (today, this cut-off, this month, last month, custom up to 366 days), filters, sortable server-side tables with a sticky totals row, and accessible SVG charts whose numbers are always in the table too.
- **Export pipeline** (`POST /reports/exports`, My exports at `/reports/exports`): every report exports as CSV or a print view, with a reason and a step-up. A CSV is built in the background with formula cells guarded, and the user is told when it is ready. The print view is A4 landscape with a "Confidential, exported by … on …" watermark. Sensitive columns (full government IDs, discount references) need their own permission and an explicit tick. Files are owner-only, audited on request and download, and deleted after 24 hours.
- **Access reviews** (`/reports/access-reviews`): a snapshot of every account with its roles, MFA, last sign-in and employee link, with separated or missing employees flagged. The reviewer decides keep, change or disable (never their own account), and signs off with a step-up. A signed-off review is permanent evidence.
- **Dashboard widgets:** Today's sales (against the same day last week), Top products (7 days), Payroll status, Headcount and Pending actions.
- **Tests:** a 90-day seeded dataset (1,500 sales, voids and refunds, 6 released runs for 30 employees) reconciles every report with the source modules; 1-year queries are checked with `EXPLAIN` and timed in the benchmark group. The e2e covers scope, exports, the access review and every report page in all 9 projects.

### Changed — Spec 11

- The employee directory and audit log CSV exports moved to the export pipeline; `GET /employees/export` and `POST /audit-logs/export` are gone.
- `GET /pos/sales` for a Supervisor is limited to their assigned terminals unless they hold `reports.sales_all`.
- `make up` also starts the queue worker and the scheduler.

### Added — Spec 10: Payroll

- **Pay runs** (`/payroll`): a run per period and group, with the default rule set picked by date and group, or another one with a reason. Entries cover everyone employed at any point in the period. "Sync employees" adds anyone missing.
- **Run grid** (`/payroll/runs/:id`): inline hours, warning and error badges, and run totals. The keyboard moves with arrows, Home and End; below tablet width the rows become cards. The action bar shows Compute, Sync, Submit, Approve, Reject, Release and Print payslips by state and permission.
- **Entry drawer:** hours, rates (a change needs a reason), loan and savings amounts, four labelled other deductions and signed adjustments. A live preview (300 ms) shows the breakdown without saving.
- **Workflow:** DRAFT → COMPUTED → SUBMITTED → APPROVED → RELEASED. Any edit returns the run to DRAFT. Approve, reject and release need re-authentication. Separation of duties (`PAYRUN_SOD_VIOLATION`): the approver and the releaser differ from the creator, the submitter and every editor, and nobody edits their own entry. Release is idempotent. It posts the loan ledger once, closes loans at 0, grows savings and publishes payslips. A released run refuses every change (409).
- **Cut-off 2 true-up** against the released cut-off 1 entry (`PRIOR_CUTOFF_NOT_RELEASED` while it is unreleased).
- **Payslips:** browser print in A4 and half-A4 with a "Confidential" mark, YTD, batch print per run, and My Payslips (`/me/payslips`) for the employee's own released payslips.
- **Rule sets** (`/payroll/rule-sets`): seeded `LEGACY_2019`, `LEGACY_2019_TABLE`, `PH_2025` and `PH_2025_MONTHLY`. Clone, a draft editor with a bracket table and a live monotonicity check, activation with re-auth (retires the code's previous version), and a calculator sandbox.
- **Loans and savings** (`/payroll/loans`): amortization, pause and close, ledger history, and savings deposits that grow on each release.
- **Periods:** semi-monthly and monthly generation per year, with the weekend pay-date rule.
- **Payroll settings tab:** other-deduction labels and the weekend pay-date rule.
- **`PayrollReader`** and the `PayRunSubmitted`, `PayRunApproved` and `PayRunReleased` events for Spec 11.
- **Tests:** shared payroll fixtures; tax monotonicity from ₱0 to ₱500,000; a 500-input preview property test; SoD, idempotency, BOLA, schema, grant and log-scrub tests. The e2e runs the full workflow in all 9 projects.

### Changed — Spec 10

- Employees accept the `MONTHLY` payroll group.
- A user can't link their own account to an employee, and changing the link needs a reason (closes Spec 07 security finding 1).
- `<app-drawer>` styles moved to `components.css`. The list tables for runs, rule sets and payslips link whole rows.

### Added — Spec 09: POS selling

- **Register** (`/pos`): full-bleed, tablet-first selling screen. It shows the terminal header (shift, cashier, Online/Offline), product tiles from the published layout, search by name, SKU or barcode, and the cart. The cart has quantity −/+ or typed (1–9,999), per-line discounts (Senior/PWD with a reference), modifiers and live totals from the JS calculator. Payment uses a cash keypad with quick amounts, card (external: brand, last 4, approval code) and e-wallet (external: provider, reference), split tenders and change against the cart total. Shortcuts: F2, F4, F8 and Esc.
- **Shifts:** pick a terminal, open with a float, cash in and out (up to ₱10,000, audited), X-reading. Close with a denomination count (re-auth): expected, counted and variance are shown live. A variance over the limit needs a note and a supervisor. A supervisor may close another cashier's shift. Closing writes the Z-reading.
- **Sales API:** `POST /pos/quotes` and `POST /pos/sales`. The server re-prices from the published snapshot and answers 409 `PRICE_CHANGED` with the new quote. Requests are idempotent. Receipt numbers are continuous per terminal.
- **Receipts:** 58 mm and 80 mm print view (width remembered per device), VAT breakdown, masked Senior/PWD reference with signature lines, reprints marked and audited, and the legal line from the POS settings.
- **Voids and refunds:** single-use supervisor authorizations, valid for 2 minutes, never self-issued. A void must happen within the open shift. A partial refund is chosen by line and quantity, within the refund window.
- **Sales lookup:** `GET /pos/sales`, limited to the session's terminal; holders of `reports.sales` see every terminal.
- **POS settings tab:** variance limit (money input), refund window, and BIR accreditation with permit numbers.
- **PAN check** on every free-text POS field (`PAN_DETECTED`).
- **`SalesReader`** and the `ShiftOpened`, `ShiftClosed`, `SaleCompleted`, `SaleVoided` and `RefundIssued` events for Spec 11.
- **Calculator parity:** shared fixtures run in PHP and JS, plus a seeded random-cart property test.
- **Tests:** domain, feature, schema, grant and concurrency tests (20 parallel sales), and a scripted-day close test. The e2e runs the acceptance flow keyboard-only, plus double submit, price change, void, BOLA and latency, in all 9 projects. `make bench` runs 100 sequential sales; the local p95 is 23.9 ms.

### Changed — Spec 09

- Problem details may carry extension members; the frontend `ApiError` keeps them (`extensions`).
- Settings int keys ending in `_centavos` use the money input.
- `/auth/me` returns the terminal bound to the session.

### Added — Spec 08: POS catalog and builder

- **Product library** (`/pos-admin/products`): items and bundles with SKU, barcode, price (1 centavo to ₱10,000,000), tax mode, modifier groups and options, bundle components and a WebP image; archive instead of delete; price changes audited with before and after.
- **Profiles and builder** (`/pos-admin`, `/pos-admin/profiles/:id`): theme colour (4.5:1 against white) and logo, subpages, placements with price overrides, tile colours and custom fields (`text` with formats including ISBN, `number`, `select`, `boolean`), allowed discount types, a live preview built from the shared `pos-tile-grid`, validation with path-specific problems, publish with step-up, version history, view and restore as draft, duplicate, archive and unarchive.
- **Reorder:** drag with Pointer Events, plus move buttons and arrow keys on a handle, announced in a live region; focus stays on the moved row.
- **Discount types** (`/pos-admin/discounts`): seeded SENIOR, EMPLOYEE, REGULAR, NONE and the disabled `SENIOR_PWD_STATUTORY` (VAT-inclusive profiles only).
- **Terminals** (`/pos-admin/terminals`): profiles with one default and assigned cashiers; the user account page lists a user's terminals.
- **Layout API:** `GET /pos/terminals/{id}/layout` for assigned cashiers (403 `TERMINAL_NOT_ASSIGNED` otherwise), with an ETag and 304; drafts never reach it.
- **`CatalogReader`** for Spec 09: layouts, server-side line pricing by published version, discount types and terminals; `CatalogPublished` after commit.
- **Permission** `catalog.read` (Super Admin, Admin, Auditor); a "POS admin" navigation group.
- **Shared components** `pos-tile`, `pos-tile-grid` and `pos-page-tabs`.
- **Demo data** (local and staging): Food, Books and Pizza profiles on terminals T01 and T02.
- **Tests:** domain, feature, schema and grant tests; Vitest for components and pages; e2e for the acceptance criteria in all 9 Playwright projects.

### Changed — Spec 08

- Row links in tables and reorder names have a 44 px minimum width as well as height.
- The phone navigation drawer scrolls instead of shrinking its sections, so a long menu no longer covers the theme switch.
- The authorization matrix accepts an object-level 403 code (`TERMINAL_NOT_ASSIGNED`) from a role that holds the route's permission.

### Added — Spec 07: Employees

- **Employee records** (`/people/employees`): registration with an immutable number from the
  `employees.number_pattern` setting (default `EMP-{YYYY}-{seq:4}`, by company year, under a row lock);
  Philippine government IDs validated by format, encrypted (AES-256-GCM) and, for SSS and TIN,
  unique through blind indexes; pay defaults (rates up to ₱1,000,000 an hour, up to 999.99 basic hours).
- **Sensitive data:** always masked in GET (hint for IDs and the bank account); per-field Reveal after
  step-up, audited with field names only. New permissions `employees.read_pay_ids` (Payroll Officer) and
  `employees.read_directory` (IT Admin: number and name only).
- **Pages:** employee list with search, filters, exact SSS/TIN search for callers who may reveal IDs,
  and cards on phones; profile with masked fields, history, photo and linked account; an eight-tab
  registration and edit form (If-Match, stale-edit prompt, Replace for masked fields, photo by consent);
  departments and positions (`/people/settings`) with deactivate instead of delete.
- **Archive and reinstate:** archiving disables the linked user account and ends its sessions in the
  same transaction; reinstating keeps the number.
- **CSV export:** step-up, a required reason, sensitive columns only when ticked and permitted,
  10,000-row limit, CSV-injection guard, audited.
- **User accounts:** create and update accept `employee_id` (one account per employee); the create
  user form has an employee picker, prefilled from a profile's "Create user account".
- **Guards:** `permission:a|b` accepts either permission, in the API and in the frontend.
- **Tests:** unit, feature and e2e scenarios in all 9 Playwright projects.

### Changed — Spec 07

- The Laravel encrypter uses AES-256-GCM (ADR 028 item 1); run `make fresh` once to rebuild local data.

### Added — Spec 06: Admin shell, settings and audit viewer

- **Admin shell:** navigation grouped by module (Dashboard, POS, People, Payroll, Reports, Administration)
  from a registry later specs add to; a user menu with My account and Sign out; a session timer; an
  environment badge (LOCAL, STAGING, PRODUCTION).
- **Dashboard** at `/`: Security and System widgets from a server-side widget registry, each shown only
  with its permission and cached for 60 s per user. Users without `dashboard.view` go to My account.
- **Settings** (`/admin/settings/:group`): company, regional, security and privacy groups, with forms built
  from the server's settings schema, If-Match on save, field errors, a stale-edit notice and a view-only
  mode for `settings.read`. Company logo upload (JPEG, PNG or WebP up to 5 MB, re-encoded to PNG, served
  at `GET /api/v1/company/logo`).
- **Security settings:** idle and absolute timeouts, cashier idle timeout, lockout threshold, minimum
  password length and extra roles that must use MFA, all read by Identity on the next request.
- **Regional settings** (time zone, date format, currency display) on `/auth/me`, used by the frontend's
  date and money formatters.
- **Privacy notice:** versioned Markdown notices, a public `/privacy` page, and a server-side gate
  (403 `PRIVACY_ACK_REQUIRED`) with an acknowledgment modal until the current version is acknowledged.
- **Audit log viewer** (`/admin/audit`): filters, server paging, a table that becomes cards on phones, a
  before/after drawer with redacted values, chain verification over a date range, and CSV export
  (step-up, 10,000-row limit, CSV-injection guard). Both verify and export are audited.
- **New permission** `settings.read` (Super Admin, Administrator, Auditor).
- **Frontend:** `app-drawer` side sheet; the API client sends `FormData` and can return raw responses.
- **Tests:** e2e scenarios for the admin shell, settings, audit viewer and privacy acknowledgment in all
  nine Playwright projects.

### Changed — Spec 06

- Identity's session settings moved to the Settings `security` group (ADR 026 item 4).
- `/` is the signed-in dashboard; signed-out visitors go to the sign-in page.
- Audit subjects may have a dotted type and no ID (ADR 026 item 19).
- nginx allows 6 MB on the logo upload route only; the PHP image includes GD (ADR 027).
- `.stack` columns can shrink, so wide tables scroll inside their region.

### Fixed — Spec 06 CI

- A 429 on `GET /auth/me` no longer signs the user out in the browser: the session waits for
  Retry-After (at most 10 s) and asks once more. A 401 still means signed out.
- The general API limit can be set with `RATE_LIMIT_API_PER_MINUTE` (default 120). The CI e2e job sets
  it to 1000, because one worker drives the shared Super Admin session through every test and passed
  120 per minute (chromium-768 was sent to sign-in mid-run).

### Added — Spec 05: Identity and access

- **Sign-in:** username and password (Argon2id, NIST 800-63B policy with an offline breached-password list),
  TOTP MFA with single-use recovery codes, forced password change and MFA enrolment stages, generic errors
  with equal timing, and a lockout that doubles up to 24 hours. Wrong passwords, MFA codes and step-up
  attempts all count toward it.
- **Sessions:** Sanctum SPA cookie mode with `__Host-session`, CSRF, regeneration at every stage, 15-minute
  idle and 12-hour absolute timeouts (configurable within bounds), an idle warning, and list/revoke of
  one's own sessions.
- **Password reset:** hashed single-use 60-minute tokens, mail sent after the response, all sessions
  revoked, and a "password changed" notice.
- **Step-up re-authentication** (`/auth/reauth`, `reauth` middleware, `app-reauth-dialog`) for role
  changes, MFA reset and MFA changes.
- **Roles and permissions:** 11 seeded roles and 21 permissions as reference data, privileged-role rules,
  segregation of duties, and a limit of one to three active Super Admins under a MySQL named lock.
- **User administration:** list, create (reset link or one-time password), edit with ETags, roles, disable,
  enable, unlock, reset MFA, force a password reset and revoke sessions, all audited.
- **My Account:** password, MFA set-up and turn-off, recovery codes, sessions and recent security activity.
- **CLI:** `iam:create-super-admin`, `iam:purge`; `make admin`.
- **Tests:** the authorization-matrix harness (every guarded route × every role), the end-to-end identity
  scenario in all nine Playwright projects, and keyboard-only sign-in.

### Changed — Spec 05

- `make e2e` resets `erp_dev` before each run (ADR 025).
- `api:drift` also fails when a route's guard differs from its documented `x-permission`.
- `db:grants` resets each user's table and column grants before applying `grants.sql`, so removed grants
  disappear.
- `app_rw` can no longer delete from `iam_users`.
- An email change made by an administrator is announced to the old address.
- Forgot-password sends at most 3 mails per account an hour.

### Added — Spec 04: Foundation and walking skeleton

- **Local stack:** Docker Compose with nginx (TLS from a local dev CA), PHP-FPM 8.4, MySQL 8.4 LTS (TLS,
  four least-privilege users), MinIO (S3) and Mailpit, plus Node and Playwright tool containers. Make targets: `setup`, `up`, `install`,
  `fresh`, `build`, `test`, `fixtures`, `e2e`, `hooks`, `ci` and one target per CI job.
- **Backend (Laravel 13):** a modular monolith with ten modules under `backend/modules`. Deptrac and Pest
  architecture tests enforce module boundaries and Domain purity.
- **Shared kernel:** `Math::divRoundHalfUp`, `Money` (integer centavos), `Rate` (ppm), `Hours` (×100),
  ULIDs, `Clock`, `EventBus`, `TransactionManager`, `ListQuery` and `Paginator`.
- **HTTP platform:**
  - RFC 9457 Problem Details with a stable `code` and `trace_id`; no stack traces when debug is off.
  - JSON-only requests; `StrictFormRequest` rejects unknown fields.
  - Security headers, CORS and named rate limiters.
  - Idempotency keys with an atomic claim, replay of the stored response, 409 while in progress and 422
    when a key is reused with a different body.
  - ETag and If-Match helpers.
  - `/api/v1/health` (public) and `/api/v1/health/ready` (localhost or monitor IPs only).
- **Audit:** `AuditLogger` writes a hash chain to `aud_logs`, serialised on `aud_chain_head`, with field
  classification and redaction. `audit:verify` names the first broken row.
- **Settings:** `SettingsReader` with a cached reader and a database store.
- **Database:**
  - The `db:grants` command applies least-privilege grants; `app_rw` cannot change `aud_logs`.
  - A schema linter enforces the 01b rules (prefixes, types, charset, ULIDs, money and rate columns,
    indexed foreign keys, no cross-module foreign keys, no card data).
- **Storage:** the `storage:ensure-bucket` command creates the local MinIO bucket.
- **Frontend (vanilla JS, Vite 8):**
  - An `html` tagged template that escapes by default, with Trusted Types under a strict CSP. ESLint bans
    HTML sinks outside `core/html.js`.
  - Core modules: router, API client, session, store, events, forms, money and rate, errors,
    idempotency and a11y.
  - Design-system tokens and styles: light and dark themes, plus print styles.
  - Components: app shell, data table (cards or scroll layout), toast, modal, confirm, form field,
    money input, pagination and tabs.
  - Error pages for 401, 403, 404, 419, 429 and 500.
  - A component gallery, included only in builds made with `VITE_ENABLE_GALLERY=true`.
- **Shared fixtures:** money and rounding fixtures in `shared/fixtures`, run by both the PHP and the JS
  test suites.
- **API contract:** `docs/openapi.yaml` (OpenAPI 3.1), linted by Spectral. `api:drift` fails when routes
  and the document disagree, and an architecture test requires a permission on every non-public route.
- **CI and supply chain:**
  - A GitHub Actions workflow (php, js, e2e, security, openapi and migrations jobs) with SHA-pinned
    actions and digest-pinned tool images.
  - Dependabot with a seven-day cooldown.
  - Semgrep, Gitleaks (CI and a pre-commit hook that also works in git worktrees) and `composer audit`
    / `npm audit`.
  - Coverage at least 80%, and an architecture canary that proves the boundary checks fail when they
    should.
- **UI test matrix:** Playwright with axe across nine projects: Chromium at 320, 390, 768, 1024, 1366
  and 1920 px, WebKit at 390 and 1024 px, and Firefox at 1920 px.
- **Docs:** ADRs 001–016, runbooks for local development and repository settings, and the README quick
  start.

### Fixed — found during Spec 04 verification

- Failed-query log messages no longer include bound values or quoted literals (LOG-04).
- The MySQL init script no longer breaks on a new data volume (escaped the `erp_test%` grant in the heredoc).
- The Gitleaks pre-commit hook now scans commits made in git worktrees.
- Keyboard focus shows a solid 2px outline that meets 3:1 contrast in both themes (WCAG 1.4.11; ADR 008 amendment).
