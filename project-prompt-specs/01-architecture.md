# 01 — Architecture Standard (modular monolith)

> Standard: read with every spec. It defines how code is organized. Specs 04–14
> fill it in.

## 1. Style

The system is a **modular monolith**: one deployable application, split into
**modules** with hard boundaries. Each module owns its domain logic, its tables
and its HTTP endpoints. Modules talk to each other only through **published
contracts** (PHP interfaces and DTOs) and **domain events**. Any module could
later be extracted into a service without rewriting its callers.

## 2. Modules

| Module | Owns (table prefix) | Responsibility | Publishes contracts | Emits events |
|---|---|---|---|---|
| **Shared** (kernel) | — | Value objects (Money, Rate, Hours, Ulid), math helpers, Clock, event bus, base exceptions, pagination | everything below uses it | — |
| **Identity** | `iam_` | Users, credentials, MFA, sessions, roles, permissions, terminal assignment | `CurrentUser`, `Authorizer`, `UserDirectory` | `UserLoggedIn`, `LoginFailed`, `UserLockedOut`, `UserCreated`, `RolesChanged`, `MfaChanged`, `PasswordChanged` |
| **Audit** | `aud_` | Append-only, hash-chained audit trail | `AuditLogger` | — |
| **Settings** | `sys_settings` | Typed, validated, versioned configuration | `SettingsReader` | `SettingsChanged` |
| **Employees** | `hr_` | Employee records, departments, positions, photos | `EmployeeDirectory` | `EmployeeRegistered`, `EmployeeUpdated`, `EmployeeArchived` |
| **Catalog** | `cat_` | POS profiles, subpages, products, modifiers, bundles, discount types, terminals config, publishing | `CatalogReader` (published layouts, price lookup) | `CatalogPublished` |
| **Sales** | `pos_` | Shifts, carts/quotes, sales, payments, receipts, voids, refunds | `SalesReader` | `ShiftOpened`, `ShiftClosed`, `SaleCompleted`, `SaleVoided`, `RefundIssued` |
| **Payroll** | `pay_` | Rule sets, periods, pay runs, entries, loans, payslips | `PayrollReader` | `PayRunSubmitted`, `PayRunApproved`, `PayRunReleased` |
| **Reporting** | `rpt_` | Read models (projections), report queries, exports, dashboard aggregation | `DashboardWidgetRegistry` | `ExportReady` |
| **Privacy** | `prv_` | DSARs, consent records, retention jobs, incident register | — | `DsarCompleted`, `IncidentRecorded` |

**Dependency rules** (enforced by Deptrac in CI; a violation fails the build):

```
Shared        ← every module may depend on Shared
Identity      → Shared, Audit(contract), Settings(contract)
Employees     → Identity(contract), Audit, Settings
Catalog       → Identity(contract), Audit, Settings
Sales         → Catalog(contract), Identity(contract), Employees(contract), Audit, Settings
Payroll       → Employees(contract), Identity(contract), Audit, Settings
Reporting     → *(contracts only) + subscribes to events
Privacy       → *(contracts only)
Audit, Settings → Shared only
```

- A module may use **another module's `Contracts/` namespace only**. Its
  Domain, Application and Infrastructure are private.
- **The database plan** (conventions, every table, ownership, DB users) is `01b-database-standard.md`.
- **No cross-module database access.** No joins across module prefixes, and no
  using another module's Eloquent models. Reporting builds its own projections
  from events.
- If two modules need each other, invert the dependency: the consumer defines an
  interface and the provider implements it. For example, Identity defines
  `EmployeeLookup` with a null implementation until spec 07 binds the real one.

## 3. Layers inside each module

```
modules/<Module>/
  Domain/           Pure PHP. Entities, value objects, domain services, domain events,
                    repository INTERFACES, policies/invariants. No Laravel, no SQL, no HTTP.
  Application/      Use cases (one class per command/query), DTOs, transactions,
                    authorization checks, event dispatch. Depends on Domain only.
  Infrastructure/   Eloquent models, repository implementations, external gateways
                    (S3, mail, TOTP), query objects for read models.
  Http/             Controllers (thin), FormRequests (validation), API Resources
                    (response shaping), routes.php.
  Contracts/        Public interfaces and DTOs other modules may use.
  Database/         Migrations, seeders, factories.
  Tests/            Unit (Domain/Application), Feature (HTTP), Architecture.
  ModuleServiceProvider.php   Bindings, routes, event listeners, widget registration.
```

Rules:
- **Controllers** only do: validate (FormRequest) → call one use case → return a
  Resource. No business logic.
- **Use cases** are `final` classes with an `__invoke` or `handle` method,
  constructor-injected dependencies, and one transaction boundary
  (`TransactionManager` interface).
- **Domain objects** are framework-free and use `readonly` value objects. They
  enforce their own invariants by throwing `DomainRuleViolation` with a stable
  error code.
- **Writes** go through domain entities and repositories. **Reads** for lists
  and reports may use query objects with the query builder directly (CQRS-lite)
  and return DTOs. Never return Eloquent models from a module boundary.
- **Calculators** (POS pricing, payroll) are pure Domain services: deterministic,
  no I/O, covered by the shared fixtures.

## 4. Cross-cutting mechanisms (built in spec 04, used everywhere)

| Concern | Mechanism |
|---|---|
| Module loading | `app/Providers/ModuleLoader` auto-registers each `modules/*/ModuleServiceProvider` |
| Authorization | Permission strings (`employees.read`) checked in use cases via `Authorizer`; Laravel Policies for object-level checks (BOLA) |
| Validation | FormRequests at HTTP; domain invariants in entities; same rules mirrored in JS for UX only (the server is the authority) |
| Errors | Domain/Application exceptions map to RFC 9457 Problem Details in one exception renderer (see 02) |
| Events | In-process event bus. Audit listeners run **synchronously in the same transaction**; projections run **after commit**; heavy work is **queued** (database queue driver) |
| Idempotency | `Idempotency-Key` middleware backed by `sys_idempotency_keys` |
| Audit | `AuditLogger::record(action, subject, before, after, reason?)`; sensitive fields redacted by a classification map |
| Encryption | `EncryptedString` cast/value object for field-level encryption; `BlindIndex` (HMAC-SHA256) for exact-match search |
| Clock | `Clock` interface (no direct `now()` in Domain), so tests can freeze time |
| Files | `FileStorage` interface (S3 in prod, MinIO locally); images re-encoded and EXIF-stripped |
| Settings | `SettingsReader` cached per request; invalidated by `SettingsChanged` |
| Dashboard | Modules register widgets with `DashboardWidgetRegistry` (backend) and `widgetRegistry` (frontend) |

## 5. Repository layout

```
/backend
  app/                    Framework glue only (providers, exception renderer, middleware)
  modules/                Shared, Identity, Audit, Settings, Employees, Catalog, Sales,
                          Payroll, Reporting, Privacy
  config/  routes/api.php (mounts /api/v1 and loads module routes)
  deptrac.yaml  phpstan.neon  pint.json  pest.php
/frontend
  index.html
  src/
    core/                 router.js, api-client.js, session.js, permissions.js, html.js (escaping
                          template tag), forms.js, money.js, rate.js, events.js, store.js,
                          idempotency.js, errors.js, a11y.js
    components/           app-shell, app-nav, app-data-table, app-form-field, app-money-input,
                          app-modal, app-confirm, app-toast, app-pagination, app-image-upload,
                          app-tabs, app-empty-state, app-reauth-dialog
    modules/<module>/     pages/*.js (one route = one page module, lazy-loaded),
                          services/*.js (API calls), calc/*.js (pure calculators where needed)
    styles/               tokens.css (design tokens), base.css, print.css (receipts/payslips)
/shared/fixtures          pos/*.json, payroll/*.json  (used by Pest AND Vitest)
/infra                    terraform/, nginx/, php-fpm/, systemd/, scripts/
/docs                     openapi.yaml, adr/, specs-progress.md, CHANGELOG.md, security/,
                          privacy/, runbooks/
/.github/workflows        ci.yml, deploy.yml
docker-compose.yml  Makefile
```

## 6. Frontend architecture

- **SPA shell** served as static files (S3 + CloudFront in production). It talks
  only to `/api/v1` on the **same origin**, so no CORS is needed.
- **Router:** History API, route table with `permission` and `lazy` loader, and
  guards for authentication, MFA and permissions. Unknown route → 404 page.
- **Page modules** export `{ title, permission, render(container, params), destroy() }`.
- **Rendering:** the `html` tagged template in `core/html.js` **escapes every
  interpolation by default** and returns a `DocumentFragment`.
  - Never assign untrusted strings to `innerHTML`.
  - Trusted Types are enforced through CSP.
- **Components:** Custom Elements with light DOM, configured by attributes and
  properties, communicating through `CustomEvent`s. No global mutable state
  except `session` (current user and permissions) and a small `store` with
  explicit subscriptions.
- **API client** (`core/api-client.js`) is the only place that calls `fetch`. It:
  - adds the CSRF header and `Idempotency-Key` where required,
  - parses Problem Details into typed errors,
  - turns 401 into the login screen, 419 into a CSRF refresh and retry,
    423/403 into a message, and 429 into a back-off message.
- **Forms:** one `forms.js` helper does field binding, client-side validation
  hints, server error mapping (`errors[field]`) and the dirty-state
  "unsaved changes" guard.
- **Accessibility:** WCAG 2.1 AA, which means:
  - full keyboard operation (critical for the POS),
  - visible focus,
  - labels on every input,
  - ARIA only where native semantics fall short.
- **Performance:**
  - code-split per page,
  - initial JS ≤ 150 KB gzipped,
  - no runtime dependency heavier than needed (prefer native APIs).

## 7. Coding standards

- PHP: PSR-12/PER, `final` by default, `readonly` value objects, no static
  service locators in Domain/Application, no `env()` outside config.
- JS: ES modules, no implicit globals, `const` by default, pure functions for
  calculations, JSDoc types on all exports.
- No duplicated business rules. If the POS calculator exists in PHP and JS, both
  must pass the same fixtures. Payroll math exists **only** on the server; the UI
  calls the preview endpoint.
- Every public class or function has one clear responsibility. Prefer
  composition. No "Utils" dumping grounds; helpers live in the Shared kernel with
  tests.
- Migrations are forward-only in production. Every migration also has a tested
  rollback for local use.
