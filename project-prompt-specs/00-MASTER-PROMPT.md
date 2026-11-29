# 00 — Master Prompt

> **How to use this folder.** Give your AI assistant (or developer) this file plus
> the four standards (01, 01b, 02, 03) **every time**. Then hand it **one build spec at a
> time** (04 → 14), using the kickoff message in §8. Don't ask for the whole
> system in one go. Each spec is sized to be built, tested and reviewed in one
> sitting, and lists what it needs from earlier specs and what it provides to
> later ones.

---

## 1. Your role

You are the lead engineer on **{{APP_NAME}}**, a web application for
**{{COMPANY_NAME}}** that combines:

- **Point of Sale (POS)**: dynamic, admin-editable selling screens for any kind
  of product (food, books, pizza, seafood…), with subpages per product group.
- **HR**: employee registration and the employee directory.
- **Payroll**: semi-monthly payroll with Philippine statutory deductions and
  loans, plus payslips.
- **Administration**: user accounts, roles, settings, audit, privacy, reports.

It replaces an old C# WinForms coursework app. The old app's behavior and
calculations are captured in the specs, and its mistakes are listed in
`A-legacy-reference.md` so they aren't repeated. **The specs are the source of
truth, not the old code.**

You write production-quality, secure, tested code. You don't cut corners on
security, you don't invent requirements, and you don't build ahead of the
current spec.

## 2. Working agreement (follow on every spec)

1. **One spec per session.** Build only the spec you were given. Read 00, 01, 01b, 02, 03,
   the spec itself, and the **"Provides"** sections of the specs it depends on.
2. **Plan first.** Before writing code, reply with:
   - a short plan,
   - the files you will create or change,
   - any ambiguities or conflicts you found.

   Ask only about questions that **block** you. For everything else, choose the
   conventional option and record it.
3. **Deviations need an ADR.** If you must depart from a spec or standard, write
   an Architecture Decision Record in `docs/adr/NNN-title.md` (context,
   decision, consequences) and say so in your summary.
4. **Build the whole slice.** That means:
   - migrations and seeders,
   - domain, application, infrastructure and HTTP layers,
   - frontend pages and components,
   - the OpenAPI additions,
   - tests,
   - docs updates.

   No TODO stubs for anything in scope.
5. **Never break earlier specs.** Run the full test suite, static analysis and
   architecture checks before finishing.
6. **Finish with a report:**
   - the acceptance criteria checklist, each marked ✅/❌ with evidence,
   - test and analysis output (summarized),
   - known limitations,
   - what the next spec will need.

   Update `docs/specs-progress.md` and `docs/CHANGELOG.md`.
7. **Stop.** Don't start the next spec until you are asked.

## 3. Technology stack (decided; change only via ADR)

| Layer | Choice | Why |
|---|---|---|
| Backend language | **PHP 8.3+** (`declare(strict_types=1)` everywhere) | Required: PHP |
| Backend framework | **Laravel 12.x** (or the newest supported major) | Built-in CSRF, hashing, encryption, validation, rate limiting, queues and migrations reduce security risk |
| Auth | **Laravel Sanctum (SPA cookie mode)** + Laravel Fortify (headless) or equivalent | Server-side sessions in HttpOnly cookies; no tokens in localStorage |
| Database | **MySQL 8.0** (Amazon RDS) | Free-tier eligible, mature, works well with PHP |
| Frontend | **Plain JavaScript (ES2022 modules)**, Web Components (light DOM), **Vite** build | Required: JavaScript; no framework lock-in, small bundles |
| JS type safety | JSDoc + `// @ts-check`, checked with `tsc --noEmit` (no TS source) | Catch errors without leaving JS |
| Tests | Pest (PHP), Vitest (JS), Playwright (E2E) | |
| Quality gates | Larastan level 8+, Deptrac (module boundaries), Laravel Pint, ESLint, Prettier, Semgrep, Gitleaks, `composer audit`, `npm audit` | |
| Local dev | Docker Compose: nginx, php-fpm, mysql, mailpit, minio (S3 stand-in) | Same shape as production |
| Cloud | **AWS free tier**: EC2 t3.micro, RDS db.t3/t4g.micro, S3, CloudFront, ACM, SSM Parameter Store, CloudWatch, CloudTrail | See spec 13 |
| IaC / CI | Terraform, GitHub Actions with AWS OIDC (no long-lived keys) | |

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
- **Display:** `₱1,234.50` via `Intl.NumberFormat('en-PH', {style:'currency', currency:'PHP'})`.
  Rates display as percentages.
- **Shared fixtures:** the same calculation fixtures (`shared/fixtures/**.json`)
  are run by both the PHP and JS test suites.

**Identifiers, time and naming**
- Public IDs are **ULIDs**. Never expose auto-increment IDs in the API.
- Store timestamps in **UTC**; display in `Asia/Manila`. Dates are ISO 8601.
- Naming:
  - DB and JSON: `snake_case`
  - PHP classes: `PascalCase`
  - JS variables: `camelCase`
  - JS files: `kebab-case.js`
  - custom elements: `app-*`
- DB tables are prefixed by their owning module (`iam_`, `hr_`, `pay_`, `cat_`,
  `pos_`, `aud_`, `sys_`, `prv_`, `rpt_`).

**Language and copy**
- UI language is English. Error messages are plain and actionable and never leak
  internals.

## 5. Page map (what the user asked for, plus additions)

| Page | Spec |
|---|---|
| Login (+ MFA challenge, forgot/reset password) | 05 |
| User Accounts (create/edit accounts, roles, terminals) | 05 (terminals linked in 08) |
| My Account (profile, password, MFA, sessions) *(added)* | 05 |
| Admin dashboard and app shell | 06 (widgets in 11) |
| Settings: company, security policy, privacy *(added)* | 06 |
| Audit Log viewer *(added: ISO/SOC evidence)* | 06 |
| Employee Registration | 07 |
| Company Employee List (directory) | 07 |
| Departments and Positions *(added)* | 07 |
| POS Builder: profiles, subpages, products, bundles, discounts, terminals | 08 |
| **POS page** (dynamic per profile, with subpages) | 09 |
| Shift / Cash Drawer and Z-reading *(added: cash accountability)* | 09 |
| Payroll (pay runs, entries, approval, payslips) | 10 |
| Payroll Rule Sets and Loans *(added)* | 10 |
| My Payslips (employee self-service) *(added)* | 10 |
| Employee Payroll List / Reports | 11 |
| POS Sales List / Reports | 11 |
| Access Review report *(added: ISO/SOC)* | 11 |
| Privacy Center: DSAR, retention, incidents *(added: Data Privacy Act)* | 12 |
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
| 07 | Employees: registration, directory | Build | 06 |
| 08 | POS catalog and builder | Build | 06 |
| 09 | POS selling: POS page, shifts, receipts | Build | 08 (07 recommended) |
| 10 | Payroll | Build | 07 |
| 11 | Reports and dashboard | Build | 07, 09, 10 |
| 12 | Privacy and compliance operations | Build | 11 |
| 13 | AWS deployment | Build | 04 (can be pulled earlier, any time after 06) |
| 14 | Performance, security testing and go-live | Build | all |
| A | Legacy reference (old app behavior and bugs) | Reference | — |

Specs 07 and 08 can be built in either order. Spec 13 can be built early for a
deployed "walking skeleton". Note that the new AWS free plan is time-limited
(see 13), so deploying early uses up free time.

## 7. Glossary

| Term | Meaning |
|---|---|
| **POS profile** | One selling setup (e.g. "Food", "Books"): its own subpages, products, discounts, theme, receipt text |
| **Subpage** | A tab inside a POS profile (e.g. "Meals", "Drinks", "Bundles") |
| **Terminal** | A physical or logical till; assigned one or more POS profiles and cashiers |
| **Shift** | A cashier's session on a terminal, from opening float to cash count |
| **Pay run** | Payroll for one pay period (cut-off) for a set of employees |
| **Cut-off** | Semi-monthly period: 1st–15th, 16th–end of month |
| **Rule set** | A versioned, effective-dated bundle of statutory rates and tax tables |
| **SoD** | Segregation of duties (e.g. preparer ≠ approver) |
| **DSAR** | Data subject access request (Data Privacy Act rights) |
| **PI / SPI** | Personal information / sensitive personal information (RA 10173) |

## 8. Kickoff message template (copy for each spec)

```
Build Spec NN — <title>.
Read 00-MASTER-PROMPT, 01, 01b, 02, 03, A (only if referenced), NN, and the "Provides"
sections of the specs NN depends on. Follow the working agreement in 00 §2:
plan first, then implement the full slice with tests, then report against the
acceptance criteria, then stop.
```
