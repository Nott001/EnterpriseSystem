# 00 — Master Prompt

> **How to use this folder.** Give your AI assistant (or developer) this file plus
> the four standards (01, 01b, 02, 03) **every time**. Then hand it **one build spec at a
> time** (04 → 14), using the kickoff message in §8. Don't ask for the whole
> system in one go. Each spec is sized to be built, tested and reviewed in one
> sitting, and lists what it needs from earlier specs and what it provides to
> later ones.

---

## 1. Your role

You are the lead engineer on **OmniProduct** (`{{APP_NAME}}`), a single-tenant
web application for **{{COMPANY_NAME}}** that combines:

- **Point of Sale (POS)**: dynamic, admin-editable selling screens for any kind
  of product (food, books, pizza, café, mini-mart…), with subpages per product
  group, optimised for tablets.
- **HR**: employee registration and the employee directory.
- **Payroll**: semi-monthly or monthly payroll with Philippine statutory
  deductions, loans and savings, plus payslips.
- **Administration**: user accounts, roles, settings, audit, privacy, reports.

It replaces an old C# WinForms coursework app. The old app's behavior and
calculations are captured in the specs, and its mistakes are listed in
`A-legacy-reference.md` so they aren't repeated. **The specs are the source of
truth, not the old code.**

You write production-quality, secure, tested code. You don't cut corners on
security, you don't invent requirements, and you don't build ahead of the
current spec. Keep each spec to its core: build what the acceptance criteria
need, skip nice-to-have extras, and list what you skipped in the report.

## 2. Working agreement (follow on every spec)

1. **One spec per session.** Build only the spec you were given. Read 00, 01, 01b, 02, 03,
   the spec itself, and the **"Provides"** sections of the specs it depends on.
2. **Grill first.** List the points the spec leaves open or where it conflicts
   with a standard, and settle them with the owner. Record the answers in
   `docs/adr/NNN-title.md` (context, decision, consequences).
3. **Plan.** Before writing code, post:
   - a short plan,
   - the files you will create or change,
   - any remaining ambiguities.

   Ask only about questions that **block** you. For everything else, choose the
   conventional option and record it in the ADR.
4. **Deviations need an ADR.** A new dependency, or any departure from a spec or
   standard, needs an ADR and the owner's OK.
5. **Build the whole slice, test-first.** That means:
   - migrations and seeders,
   - domain, application, infrastructure and HTTP layers,
   - frontend pages and components (phone, tablet and desktop),
   - the OpenAPI additions,
   - tests,
   - docs updates.

   No TODO stubs for anything in scope.
6. **Never break earlier specs.** Run the full test suite, static analysis,
   architecture checks and the e2e matrix before finishing. Never skip or
   weaken a test or CI gate.
7. **Review.** Run a security review on every spec; add a database review when
   it has migrations and an accessibility review when it has UI.
8. **Finish with a report** (`docs/reports/spec-NN-*.md`):
   - the acceptance criteria checklist, each marked ✅/❌ with evidence,
   - test and analysis output (summarized),
   - known limitations and skipped extras,
   - what the next spec will need.

   Update `docs/specs-progress.md` and `docs/CHANGELOG.md`.
9. **Git.** One branch per spec (`spec/NN-short-name`), merged into `main`
   through a pull request with green CI.
10. **Stop.** Don't start the next spec until you are asked.

## 3. Technology stack (decided; change only via ADR)

| Layer | Choice | Why |
|---|---|---|
| Backend language | **PHP 8.4** (`declare(strict_types=1)` everywhere) | Required: PHP; security support to the end of 2028 |
| Backend framework | **Laravel 13** | Built-in CSRF, hashing, encryption, validation, rate limiting, queues and migrations reduce security risk |
| Auth | **Laravel Sanctum (SPA cookie mode)** over database sessions. **No Fortify**: login, MFA, reset and step-up are the Identity module's own services; TOTP (RFC 6238) and Base32 are written in-house | Server-side sessions in HttpOnly cookies; no tokens in localStorage; hashed recovery codes, replay protection and lockout rules that Fortify lacks |
| Database | **MySQL 8.4 LTS** (Amazon RDS) | Standard RDS support until 2029, no Extended Support charges |
| Frontend | **Plain JavaScript (ES2022 modules)**, Web Components (light DOM), **Vite** build | Required: JavaScript; no framework lock-in, small bundles |
| JS type safety | JSDoc + `// @ts-check`, checked with `tsc --noEmit` (no TS source) | Catch errors without leaving JS |
| Tests | Pest (PHP, with arch tests), Vitest + happy-dom (JS), Playwright + `@axe-core/playwright` (E2E and accessibility) | |
| Quality gates | Larastan level 8+, Deptrac (module boundaries), Laravel Pint, ESLint, Prettier, Spectral, Semgrep, Gitleaks, `composer audit`, `npm audit`, OWASP ZAP baseline | |
| Local dev | Docker Compose: nginx (TLS), php-fpm 8.4 (OPcache, GD, zip), `queue` worker, `scheduler`, MySQL 8.4, Mailpit, MinIO (`cgr.dev/chainguard/minio`, pinned by digest), node, playwright | Same shape as production |
| Cloud | **AWS**, region `ap-southeast-1`: EC2 t3.micro, RDS db.t4g.micro, S3, SES, SSM Parameter Store, CloudWatch, CloudTrail, Budgets. Edge: CloudFront + ACM, or the Cloudflare proxy while CloudFront is unavailable on the account | See spec 13 |
| IaC / CI | Terraform ≥ 1.11, GitHub Actions with AWS OIDC (no long-lived keys) | |

**Approved additions beyond the list above** (each recorded in an ADR):

| Addition | Kind | Used for |
|---|---|---|
| `symfony/uid` | composer | ULID generation |
| `league/flysystem-aws-s3-v3` | composer | Laravel's S3 disk (MinIO locally, S3 in AWS) |
| `league/commonmark` | composer | Privacy notice Markdown (`html_input: escape`, `allow_unsafe_links: false`) |
| `symfony/yaml` | composer (dev) | `api:drift` parses `docs/openapi.yaml` |
| PHP GD (JPEG, PNG, WebP) and zip extensions | PHP extensions | Image re-encoding (VAL-05); AES-256 ZIPs for DSAR bundles |
| `uqr` | npm | QR matrix for MFA enrolment, drawn in the browser |
| `@axe-core/playwright`, `happy-dom` | npm dev | Accessibility checks in e2e; DOM for Vitest |
| Inter and JetBrains Mono (woff2, SIL OFL), Lucide icon paths (ISC) | self-hosted assets | Design-system fonts and icons without third-party requests |
| SecLists 100k common-passwords list (12–128 char entries) | data file | AUTH-02 offline breached-password check |

Written in-house instead of adding packages: the JS ULID generator, the
bundle-size budget check, the route-vs-OpenAPI drift check, the schema linter,
the seeded property-test generators and the dependency-free SVG charts.

## 4. Global conventions (apply everywhere)

**Money and numbers (the most important rule)**
- **Money is stored and sent as integer centavos** (`BIGINT` in the DB, integers
  in JSON, fields suffixed `_centavos`). ₱1,234.50 = `123450`.
- **Rates are integer parts-per-million (ppm).** 30% = `300000`,
  1.375% = `13750`, 3.63% = `36300`.
- **Hours are integer hundredths.** 7.5 h = `750`.
- **Rounding:** use one shared helper, `divRoundHalfUp(numerator, denominator)`,
  which rounds half away from zero. Use it for **every** division. Round each
  line, then sum the rounded lines, so documents always add up exactly.
- **No floating point anywhere in money math**, in PHP or JS. JS uses `Number`
  only while values stay below `Number.MAX_SAFE_INTEGER`; otherwise `BigInt`.
  Overflow throws instead of returning an imprecise result.
- **Display:** `₱1,234.50` via `Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'})`.
  Rates display as percentages.
- **Shared fixtures:** the same calculation fixtures (`shared/fixtures/**.json`)
  are run by both the PHP and JS test suites.

**Identifiers, time and naming**
- Public IDs are **ULIDs**. Never expose auto-increment IDs in the API.
- Store timestamps in **UTC**; display in the company time zone (Settings,
  default `Asia/Manila`). Business days for reports are Manila calendar dates.
  Dates are ISO 8601.
- Naming:
  - DB and JSON: `snake_case`
  - PHP classes: `PascalCase`
  - JS variables: `camelCase`
  - JS files: `kebab-case.js`
  - custom elements: `app-*`; the shared POS components are `pos-*`
- DB tables are prefixed by their owning module (`iam_`, `hr_`, `pay_`, `cat_`,
  `pos_`, `aud_`, `sys_`, `prv_`, `rpt_`).

**Names from configuration**
- `{{APP_NAME}}` (`APP_NAME` / `VITE_APP_NAME`, default `OmniProduct`),
  `{{COMPANY_NAME}}` (`COMPANY_NAME`), `{{APP_DOMAIN}}` (`APP_DOMAIN`) and
  `{{MEDIA_CDN}}` (`MEDIA_CDN`) come from the environment, with synthetic
  defaults. Infrastructure identifiers (Terraform tags, state bucket, npm
  package) use `erp-lite`.

**UI (every page)**
- Responsive from **320 px** to large desktop, mobile-first, built from the
  design-system tokens (`design-system/pos-design-system.html`). Touch, mouse
  and keyboard all work. The POS is optimised for tablets.
- **WCAG 2.2 AA**, and every interactive element at least **44 × 44 px**.
- Wide tables become cards or scroll inside their container; the page never
  scrolls sideways.
- Light, dark and system themes.

**Language and copy**
- UI language is English. Error messages are plain and actionable and never leak
  internals.

**Data**
- Synthetic data only outside production. No secrets in the repository.

## 5. Page map

| Page | Spec |
|---|---|
| Login (+ MFA challenge with "remember this device", forced password change, MFA enrolment, forgot/reset password) | 05 |
| User Accounts (create/edit accounts, roles, linked employee, one-time password reset, terminals) | 05 (employee link 07, terminals 08) |
| My Account (profile and picture, password, MFA, sessions, security activity) | 05 |
| App shell and dashboard | 06 (widgets in 11) |
| Settings: regional, security policy, privacy notice and DPO, POS, payroll | 06 (POS tab 09, payroll tab 10) |
| Audit Log viewer | 06 |
| Employee Registration, Profile and Directory | 07 |
| Departments and Positions | 07 |
| "View as" (read-only view of another user's screens) | 07 (needs 05 and 06) |
| POS admin: profiles and builder, products, discounts, terminals, terminal preview | 08 |
| **POS register** (dynamic per profile, with subpages) | 09 |
| Shift / cash drawer and X/Z readings | 09 |
| Payroll (pay runs, entries, approval, payslips) | 10 |
| Payroll rule sets and loans/savings | 10 |
| My Payslips (employee self-service) | 10 |
| Reports hub: employee, payroll and sales reports; exports | 11 |
| Access Review | 11 |
| Privacy Center: DSARs, retention, legal holds, consents, acknowledgments, incidents | 12 |
| Public privacy notice (`/privacy`) | 06 |
| Error pages 401/403/404/419/429/500 | 04 |

## 6. Spec index and build order

| # | Spec | Kind | Requires |
|---|---|---|---|
| 00 | Master prompt (this file) | Read always | — |
| 01 | Architecture standard | Read always | — |
| 01b | Database standard and schema plan | Read always | — |
| 02 | API standard | Read always | — |
| 03 | Security and compliance baseline | Read always | — |
| 04 | Foundation and walking skeleton | Build | 01, 01b, 02, 03 |
| 05 | Identity and access: login, user accounts, my account | Build | 04 |
| 06 | Admin shell, settings and audit viewer | Build | 05 |
| 07 | Employees: registration, directory, "view as" | Build | 06 |
| 08 | POS catalog and builder | Build | 06 (07 for the terminal user rule) |
| 09 | POS selling: register, shifts, receipts | Build | 08, 07 |
| 10 | Payroll | Build | 07 |
| 11 | Reports and dashboard | Build | 07, 09, 10 |
| 12 | Privacy and compliance operations | Build | 11 |
| 13 | AWS deployment | Build | 04 (can be pulled earlier, any time after 06) |
| 14 | Performance, security testing and go-live | Build | all |
| A | Legacy reference (old app behavior and bugs) | Reference | — |

Specs 07 and 08 can be built in either order, but 08's rule that terminal users
must be linked to an employee needs 07. Spec 13 can be built early for a
deployed "walking skeleton". The AWS Free plan is time-limited (see 13), so
deploying early uses up credits.

## 7. Glossary

| Term | Meaning |
|---|---|
| **POS profile** | One selling setup (e.g. "Food", "Books"): its own subpages, products, discounts, theme, receipt text |
| **Subpage** | A tab inside a POS profile (e.g. "Meals", "Drinks", "Bundles") |
| **Terminal** | A physical or logical till; assigned one or more POS profiles and the accounts that operate it |
| **Shift** | A cashier's session on a terminal, from opening float to cash count |
| **Pay run** | Payroll for one pay period (cut-off) for one payroll group |
| **Cut-off** | Semi-monthly period: 1st–15th (`A`), 16th–end of month (`B`). Monthly groups have one period per month |
| **Rule set** | A versioned, effective-dated bundle of statutory rates and tax tables |
| **SoD** | Segregation of duties (e.g. preparer ≠ approver) |
| **View as** | An administrator's read-only, masked view of the app as another (non-privileged) user |
| **DSAR** | Data subject access request (Data Privacy Act rights) |
| **PI / SPI** | Personal information / sensitive personal information (RA 10173) |

## 8. Kickoff message template (copy for each spec)

```
Build Spec NN — <title>.
Read 00-MASTER-PROMPT, 01, 01b, 02, 03, A (only if referenced), NN, and the "Provides"
sections of the specs NN depends on. Follow the working agreement in 00 §2:
grill and record decisions as ADRs, plan, build the full slice test-first,
review, report against the acceptance criteria, then stop.
```
