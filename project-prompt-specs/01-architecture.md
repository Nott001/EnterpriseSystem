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
| **Shared** (kernel) | `sys_idempotency_keys` | Value objects (Money, Rate, Hours, Ulid), math helpers, Clock, event bus, base exceptions, pagination, image re-encoder (GD), PAN detector (VAL-08), and the privacy contracts every module implements (`PersonalDataProvider`, `RetentionHandler`, `Anonymizer`, `ConsentRegistry`) | everything below uses it | — |
| **Identity** | `iam_` | Users, credentials, MFA and trusted devices, sessions, roles, permissions, profile pictures, "view as", the session's POS terminal | `CurrentUser`, `Authorizer`, `UserDirectory`, `UserAccounts`, `AccountSecurity`, `AccessReviewSource`, `SessionTerminal`, `SupervisorCredentials`, `UserAccountExtensionSlot`, `EmployeeLookup` (consumer-defined), `DemoActor` | `UserLoggedIn`, `LoginFailed`, `UserLockedOut`, `UserCreated`, `UserDisabled`, `RolesChanged`, `MfaChanged`, `PasswordChanged` |
| **Audit** | `aud_` | Append-only, hash-chained audit trail | `AuditLogger`, `AuditTrailQuery`, `AuditTrailExport`, `ClassificationRegistry`, `ActorDirectory` (consumer-defined) | — |
| **Settings** | `sys_settings`, `sys_privacy_notices` | Typed, validated, versioned configuration; privacy notice versions | `SettingsReader`, `SettingsSchema`, `PrivacyNotices`, `SettingsAuditTrail` (consumer-defined) | `SettingsChanged` |
| **Employees** | `hr_` | Employee records, departments, positions, photos | `EmployeeDirectory`, `EmployeeExportRows` | `EmployeeRegistered`, `EmployeeUpdated`, `EmployeeArchived` |
| **Catalog** | `cat_` | POS profiles, subpages, products, modifiers, bundles, discount types, terminals and their assignments, publishing | `CatalogReader` (published layouts, price lookup, terminal assignments) | `CatalogPublished` |
| **Sales** | `pos_` | Shifts, quotes, sales, payments, receipts, voids, refunds, supervisor authorizations | `SalesReader`, `SalesQuery` | `ShiftOpened`, `ShiftClosed`, `SaleCompleted`, `SaleVoided`, `RefundIssued` |
| **Payroll** | `pay_` | Rule sets, periods, pay runs, entries, loans and savings, payslips | `PayrollReader` | `PayRunSubmitted`, `PayRunApproved`, `PayRunReleased` |
| **Reporting** | `rpt_` | Read models (projections), report queries, the export pipeline, access reviews, dashboard widgets | `DashboardWidgetRegistry`, `BundleExports`, `BundleSource` | `ExportReady` |
| **Privacy** | `prv_` | Notice acknowledgments, DSARs, consent records, retention jobs, legal holds, incident register | `NoticeAcknowledgments`, `PrivacyPendingActions` | — |

**Dependency rules** (enforced by Deptrac in CI; a violation fails the build):

```
Shared        ← every module may depend on Shared
<X>Contracts  → Shared only
Identity      → Identity, Audit, Settings contracts
Audit         → Audit contracts only
Settings      → Settings contracts only
Employees     → Employees, Identity, Audit, Settings contracts
Catalog       → Catalog, Identity, Audit, Settings contracts
Sales         → Sales, Catalog, Identity, Employees, Audit, Settings contracts
Payroll       → Payroll, Employees, Identity, Audit, Settings contracts
Reporting     → every module's contracts + subscribes to events
Privacy       → every module's contracts
App (glue)    → every module's contracts (adapters that bind one module's port to another's contract)
```

- A module may use **another module's `Contracts/` namespace only**. Its
  Domain, Application and Infrastructure are private.
- **The database plan** (conventions, every table, ownership, DB users) is `01b-database-standard.md`.
- **No cross-module database access.** No joins across module prefixes, and no
  using another module's Eloquent models. Reporting builds its own projections
  from events.
- If two modules need each other, invert the dependency: the consumer defines an
  interface and the provider implements it, and `app/Adapters` binds the two.
  For example, Identity defines `EmployeeLookup` (a null implementation until
  spec 07 binds the real one), Audit defines `ActorDirectory`, and Settings
  defines `SettingsAuditTrail`.
- Contracts that several modules implement for one consumer (the privacy
  contracts) live in Shared and are collected by container tags
  (`privacy.providers`, `privacy.retention_handlers`, `privacy.anonymizers`).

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
| Events | In-process event bus. Audit writes run **synchronously in the same transaction**; projection listeners are **queued after commit** (database queue, 3 tries); heavy work (exports, retention) is **queued** |
| Idempotency | `Idempotency-Key` middleware backed by `sys_idempotency_keys` |
| Audit | `AuditLogger::record(action, subject, before, after, reason?)`; sensitive fields redacted by a classification map |
| Encryption | `EncryptedString` cast/value object for field-level encryption; `BlindIndex` (HMAC-SHA256) for exact-match search |
| Clock | `Clock` interface (no direct `now()` in Domain), so tests can freeze time |
| Files | Laravel's `s3` disk (MinIO locally, S3 in AWS), private objects under random keys; every image upload goes through the shared GD `ImageReencoder` (re-encoded, EXIF/GPS stripped, original not kept) and is streamed back by the API |
| Settings | `SettingsReader` cached per request; invalidated by `SettingsChanged` |
| Dashboard | Reporting owns `DashboardWidgetRegistry` (backend) and implements the widgets, reading other modules through their contracts; the frontend maps widget keys to renderers in `widgetRegistry` |
| Navigation | Frontend modules register nav entries in `navRegistry`; the shell hard-codes nothing |
| Privacy gate | Privacy's `EnforcePrivacyAcknowledgment` middleware answers 403 `PRIVACY_ACK_REQUIRED` until the current notice is acknowledged |
| View as | Identity's `EnforceViewAs` middleware keeps a "view as" session read-only; Resources mask personal data while it is active |

## 5. Repository layout

```
/backend
  app/                    Framework glue only (providers, exception renderer, middleware,
                          Adapters/ that bind one module's port to another module's contract)
  modules/                Shared, Identity, Audit, Settings, Employees, Catalog, Sales,
                          Payroll, Reporting, Privacy
  database/               DatabaseSeeder, DemoSeeder, demo-photos/ (CC0 product photos + CREDITS.md)
  config/  routes/api.php (mounts /api/v1 and loads module routes)
  deptrac.yaml  phpstan.neon  pint.json  phpunit.xml
/frontend
  index.html  public/ (fonts, icon sprite, brand logo, theme-boot.js)
  src/
    core/                 router.js, api-client.js, session.js, html.js (escaping template tag),
                          forms.js, money.js, rate.js, events.js, store.js, idempotency.js,
                          errors.js, a11y.js, idle.js, regional.js, ulid.js,
                          nav-registry.js, widget-registry.js
    components/           app-shell, app-drawer, app-data-table, app-form-field,
                          app-money-input, app-modal, app-confirm, app-toast, app-pagination,
                          app-tabs, app-reauth-dialog; pos/ (pos-* register components)
    modules/<module>/     pages (one route = one lazy-loaded page module), services
                          (API calls), calc/ (pure calculators where needed), register.js
                          (routes, nav entries, widgets)
    styles/               tokens.css (design tokens), base.css, print.css (receipts/payslips/reports)
  e2e/                    Playwright specs and setup
/shared/fixtures          money/, pos/, payroll/ JSON fixtures (used by Pest AND Vitest)
/infra                    terraform/, nginx/, php-fpm/, mysql/, db/ (grants.sql), provision/
                          (host provisioning, systemd units), deploy/ (release and rollback
                          scripts), scripts/, tests/ (host test), zap/, certs/ (local, generated)
/docs                     openapi.yaml, adr/, reports/, specs-progress.md, CHANGELOG.md,
                          security/, privacy/, runbooks/
/.github/workflows        ci.yml, deploy.yml, terraform-plan.yml
docker-compose.yml  Makefile
```

## 6. Frontend architecture

- **SPA shell** served as static files: by nginx from the built `frontend/dist`
  locally (there is no Vite dev server; `make dev` runs `vite build --watch`,
  so the production CSP applies in development), and from the private S3
  `web` bucket in AWS. It talks only to `/api/v1` on the **same origin**, so no
  CORS is needed.
- **Router:** History API, route table with `permission` and `lazy` loader, and
  guards for authentication, MFA, forced password change, the privacy
  acknowledgment and permissions. Unknown route → 404 page.
- **Page modules** export `{ title, permission, render(container, params), destroy() }`.
- **Rendering:** the `html` tagged template in `core/html.js` **escapes every
  interpolation by default**, sanitises URL attributes, refuses unsafe
  positions and returns a `DocumentFragment`.
  - Never assign untrusted strings to `innerHTML`; ESLint bans `innerHTML`,
    `outerHTML`, `insertAdjacentHTML` and `document.write` outside `core/html.js`.
  - Trusted Types are enforced through CSP. Server-rendered Markdown (the
    privacy notice) goes through a dedicated policy that re-parses it with
    `DOMParser` and keeps an allow-list of tags and `http`/`https`/`mailto` links.
- **Components:** Custom Elements with light DOM, configured by attributes and
  properties, communicating through `CustomEvent`s. No global mutable state
  except `session` (current user, permissions, regional settings, "view as"
  state) and a small `store` with explicit subscriptions.
- **API client** (`core/api-client.js`) is the only place that calls `fetch`. It:
  - adds the CSRF header and `Idempotency-Key` where required,
  - sends `FormData` as multipart (upload routes only) and can return the raw
    response (file downloads),
  - parses Problem Details into a typed `ApiError` (keeping `errors`,
    `problems` and extension members),
  - turns 401 into the login screen, `REAUTH_REQUIRED` into the re-auth dialog
    and a retry, 419 into a CSRF refresh and retry, 423/403 into a message, and
    429 into a back-off message.
- **Forms:** one `forms.js` helper does field binding, client-side validation
  hints, server error mapping (`errors[field]`) and the dirty-state
  "unsaved changes" guard.
- **Layout (mobile-first):** breakpoints are `min-width` 720, 1100, 1280 and
  1600 px on a 320 px base. Below 720 px the shell has a 56 px top bar and an
  off-canvas drawer (modal, focus-trapped, closes on Esc and scrim tap);
  720–1279 px a 64 px icon rail with labelled tooltips; 1280 px and up the full
  248 px sidebar and 68 px top bar. The POS register drops the shell.
- **Tables:** `app-data-table` has two small-screen layouts chosen per page:
  `cards` for record lists (each row a card with title, key fields, status and
  action) and `scroll` for dense numeric grids (horizontal scroll in a
  focusable, labelled region with sticky first column and totals). From 720 px
  both render as a table that scrolls inside its container.
- **Theme:** Light / Dark / System toggle stored in `localStorage.theme`; a
  render-blocking external `theme-boot.js` prevents a flash (no inline
  scripts). Fonts and icons are self-hosted.
- **Accessibility:** WCAG 2.2 AA, which means:
  - full keyboard operation (critical for the POS),
  - a visible focus outline (`2px solid var(--focus-outline)`, offset 2 px,
    with a `forced-colors` override),
  - every interactive element at least 44 × 44 px (POS controls 48/56/64 px),
  - labels on every input, focus not hidden by sticky bars, a non-drag
    alternative for every drag interaction,
  - ARIA only where native semantics fall short.
- **Browsers:** the last two versions of Chrome, Edge and Firefox; Safari and
  iPadOS 17+; Chrome for Android.
- **Performance:**
  - code-split per page,
  - initial JS ≤ 150 KB gzipped (CI budget),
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
