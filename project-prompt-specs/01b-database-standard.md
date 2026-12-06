# 01b — Database Standard & Schema Plan

> Standard: read with every spec. This is the **single source of truth for the
> database**:
> - conventions and column types,
> - every table with its columns, keys and indexes,
> - which module owns each table and which spec creates it,
> - database users and their permissions,
> - migration rules.
>
> Each build spec's **Data** section describes intent. **Where a Data section
> and this document differ, this document wins.** If a spec needs a change
> here, update this file in the same PR (with an ADR if it changes a
> convention).

## 1. Engine and server settings (MySQL 8.4 LTS on RDS)

| Setting | Value | Why |
|---|---|---|
| Engine | InnoDB for every table | Transactions, row locks, foreign keys |
| Charset / collation (default) | `utf8mb4` / `utf8mb4_0900_ai_ci` | Full Unicode (ñ, emoji); case- and accent-insensitive search on names |
| Codes, IDs, hashes | `ascii` / `ascii_bin` | Exact, compact, fast comparisons |
| `sql_mode` | `STRICT_TRANS_TABLES,NO_ZERO_IN_DATE,NO_ZERO_DATE,ERROR_FOR_DIVISION_BY_ZERO,ONLY_FULL_GROUP_BY,NO_ENGINE_SUBSTITUTION` | Reject bad data instead of silently changing it |
| `time_zone` | `'+00:00'` | All stored times are UTC (00 §4) |
| Isolation | `REPEATABLE READ` (default) + explicit `SELECT … FOR UPDATE` for counters and state transitions | Predictable locking |
| `require_secure_transport` | `ON` (locally too, with a development CA from `make certs`) | CRY-01 |
| Authentication plugin | `caching_sha2_password` (the 8.4 default) | Supported by PDO over TLS |
| `log_bin_trust_function_creators` | `0` | No stored functions needed |
| Slow query log | on, `long_query_time = 0.5` | Spec 14 tuning |
| Stored procedures / triggers / events | **Not used.** All logic lives in the application; the only exception is listed in §7 | Keeps business rules testable in one place |

## 2. Naming conventions

| Thing | Rule | Example |
|---|---|---|
| Table | `<module prefix>_<plural noun>`, snake_case | `hr_employees`, `pos_sale_lines` |
| Module prefixes | `iam_` Identity · `aud_` Audit · `sys_` Settings/platform · `hr_` Employees · `cat_` Catalog · `pos_` Sales · `pay_` Payroll · `rpt_` Reporting · `prv_` Privacy | |
| Framework tables | Laravel defaults kept unprefixed: `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations` | |
| Primary key | `id` | |
| Public identifier | `ulid` | |
| Same-module reference | `<entity>_id` (BIGINT, real foreign key) | `pos_sale_lines.sale_id` |
| **Cross-module reference** | `<entity>_ulid` (CHAR(26), **no foreign key**) | `pay_entries.employee_ulid` |
| Actor columns | `<verb>_by` = user ULID (CHAR(26), no FK) in **every** module | `approved_by`, `created_by` |
| Timestamps | `<event>_at` | `released_at` |
| Dates (calendar) | `<name>_date` (or `date` in projections) | `pay_date` |
| Money / rate / hours | `_centavos` / `_ppm` / `_x100` | `net_centavos` |
| Encrypted / blind index | `_enc` / `_bidx` | `tin_enc`, `tin_bidx` |
| Snapshot copies | `snap_<field>` is **not** used; snapshots use the plain field name and are documented as snapshots | `pos_sale_lines.name` |
| Booleans | adjective or `is_`/`has_`/`must_`/`requires_` prefix | `active`, `is_default` |
| Indexes | `idx_<table>_<cols>` · unique `uq_<table>_<cols>` · FK `fk_<table>_<ref>` · check `chk_<table>_<rule>` | `uq_hr_employees_tin_bidx` |

**API vs database:** the API exposes ULIDs under plain names (`"employee_id": "01J…"`).
In the database, the same value lives in `employee_ulid` (cross-module) or is
resolved to the internal `id` (same module). Internal `id`s never leave the
server.

## 3. Type aliases (used in the table catalogue)

Every column is **NOT NULL** unless marked `?`.

| Alias | MySQL definition | Notes |
|---|---|---|
| `PK` | `BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY` | Clustered; fast joins |
| `ULID` | `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin` + `UNIQUE` | Public ID, generated in PHP |
| `FK→t` | `BIGINT UNSIGNED` + `FOREIGN KEY … REFERENCES t(id) ON DELETE RESTRICT ON UPDATE RESTRICT` | Same module only; **always indexed** |
| `FK→t CASCADE` | same, `ON DELETE CASCADE` | Only for owned child rows (marked) |
| `XREF` | `CHAR(26) CHARACTER SET ascii COLLATE ascii_bin` | Cross-module ULID; integrity checked by the application plus the nightly orphan check (§8) |
| `MONEY` | `BIGINT` (signed) `DEFAULT 0` | Centavos. `MONEY+` adds `CHECK (col >= 0)` |
| `RATE` | `INT UNSIGNED` + `CHECK (col <= 1000000)` | ppm |
| `HRS` | `INT UNSIGNED DEFAULT 0` + `CHECK (col <= 99999)` | Hours × 100 (max 999.99 h) |
| `QTY` | `INT UNSIGNED` + `CHECK (col BETWEEN 1 AND 9999)` | |
| `INT` / `SMALL` | `INT UNSIGNED` / `SMALLINT UNSIGNED` | Counters, sort orders |
| `BOOL` | `TINYINT(1) DEFAULT 0` + `CHECK (col IN (0,1))` | |
| `TS` | `DATETIME(6)` | UTC, microseconds. Not `TIMESTAMP` (2038 limit, implicit TZ conversion) |
| `DATE` | `DATE` | |
| `CODE(n)` | `VARCHAR(n) CHARACTER SET ascii COLLATE ascii_bin` | Machine codes, SKUs, enums |
| `STR(n)` | `VARCHAR(n)` (utf8mb4_0900_ai_ci) | Human text |
| `TEXT` | `TEXT` (utf8mb4) | Long text (≤ 64 KB) |
| `ENUM{a,b,…}` | `CODE(32)` + `CHECK (col IN ('a','b',…))` | Not MySQL `ENUM`, so adding values is a simple migration |
| `ENC` | `TEXT` | Laravel encrypter payload (AES-256-GCM, base64). Never indexed, never in WHERE |
| `BIDX` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | Hex HMAC-SHA256 of the normalized value with `BLIND_INDEX_KEY` |
| `HASH` | `CHAR(64) CHARACTER SET ascii COLLATE ascii_bin` | SHA-256 hex |
| `JSON` | `JSON` | Shape validated by the application (JSON schema per column) |
| `VER` | `INT UNSIGNED DEFAULT 1` | Optimistic lock; the ETag is derived from `ulid:version`; incremented on every update |
| `IP` | `VARCHAR(45) CHARACTER SET ascii` | IPv4/IPv6 text |
| `UA` | `STR(255)` | User agent, truncated |
| `STAMPS` | `created_at TS`, `updated_at TS` | Set by the application (Clock), not DB defaults |

**Forbidden types:** `FLOAT`, `DOUBLE` and `DECIMAL` for money or rates (use
`MONEY`/`RATE`); MySQL `ENUM`/`SET`; `TIMESTAMP`; `utf8` (3-byte). A
schema-lint test enforces this (§10).

## 4. Integrity rules

1. **Within a module:** real foreign keys, `ON DELETE RESTRICT` by default.
   `CASCADE` only for rows that have no meaning without their parent (each one
   is marked in §6).
2. **Across modules:** no foreign keys, no joins. Store the other side's ULID
   (`XREF`) plus any **snapshot fields** needed for display or history (e.g.
   employee name on a pay entry, product name on a sale line). Validate
   existence through the owning module's contract at write time.
3. **No hard deletes of business records.** Use `status`/`active` columns.
   Physical deletion and anonymization happen only through the retention or
   DSAR jobs (spec 12), and the framework/ephemeral tables are purged by
   scheduled jobs.
4. **Append-only and write-once tables** (the application DB user has SELECT and
   INSERT only; see §7): `aud_logs`, `cat_profile_versions`, `pay_loan_ledger`,
   `pay_payslips`, `prv_disposal_log`, `prv_dsar_events`, `prv_dsar_attachments`,
   `prv_incident_events`, `sys_privacy_notices` (a new notice is a new version
   row), `prv_acknowledgments`, and the sales records `pos_cash_movements`,
   `pos_cash_counts`, `pos_readings`, `pos_sale_line_modifiers`,
   `pos_payments`, `pos_refunds` and `pos_refund_lines`.
5. **Write-once-then-locked rows** (enforced in the domain layer and tests):
   - `pos_sales` and `pos_sale_lines` after completion: only `status`, void
     fields and `refunded_qty` may change;
   - `pos_readings` of type Z;
   - `pay_runs`, `pay_entries` and `pay_entry_lines` once the run is
     `released`;
   - `rpt_access_reviews` once signed off.
6. **Concurrency:**
   - Number sequences (`hr_employee_sequences`, `pos_receipt_counters`) and the
     audit chain head (`aud_chain_head`) are updated with
     `SELECT … FOR UPDATE` inside the business transaction.
   - Editable aggregates use `VER` with `UPDATE … WHERE id = ? AND version = ?`.
     0 rows updated → 412.
7. **CHECK constraints** are declared for every rule listed in §6 (MySQL 8.4
   enforces them). The application validates the same rules first, for friendly
   messages.

## 5. Schema overview (entity relationships)

Solid lines are real foreign keys within a module. Dotted lines (`..`) are
cross-module ULID references with no foreign key.

```mermaid
erDiagram
  %% Identity
  iam_users ||--o{ iam_user_roles : has
  iam_roles ||--o{ iam_user_roles : grants
  iam_roles ||--o{ iam_role_permissions : bundles
  iam_permissions ||--o{ iam_role_permissions : in
  iam_users ||--o| iam_mfa : enrolls
  iam_users ||--o{ iam_recovery_codes : owns
  iam_users ||--o{ iam_password_resets : requests
  iam_users ||--o{ iam_trusted_devices : remembers
  iam_users }o..o| hr_employees : "employee_ulid"

  %% Employees
  hr_departments ||--o{ hr_employees : employs
  hr_positions ||--o{ hr_employees : holds
  hr_departments ||--o{ hr_positions : groups

  %% Catalog
  cat_products ||--o{ cat_modifier_groups : has
  cat_modifier_groups ||--o{ cat_modifier_options : offers
  cat_products ||--o{ cat_bundle_components : "bundle of"
  cat_profiles ||--o{ cat_pages : contains
  cat_pages ||--o{ cat_page_items : places
  cat_products ||--o{ cat_page_items : "placed as"
  cat_profiles ||--o{ cat_profile_versions : publishes
  cat_profiles ||--o{ cat_profile_discount_types : allows
  cat_discount_types ||--o{ cat_profile_discount_types : in
  cat_terminals ||--o{ cat_terminal_profiles : runs
  cat_profiles ||--o{ cat_terminal_profiles : "runs on"
  cat_terminals ||--o{ cat_terminal_users : staffs
  cat_terminal_users }o..|| iam_users : "user_ulid"

  %% Sales
  pos_shifts ||--o{ pos_sales : records
  pos_shifts ||--o{ pos_cash_movements : ledger
  pos_shifts ||--o{ pos_cash_counts : counted
  pos_shifts ||--o{ pos_readings : reads
  pos_sales ||--o{ pos_sale_lines : has
  pos_sale_lines ||--o{ pos_sale_line_modifiers : with
  pos_sales ||--o{ pos_payments : paid
  pos_sales ||--o{ pos_refunds : refunded
  pos_refunds ||--o{ pos_refund_lines : lists
  pos_sale_lines ||--o{ pos_refund_lines : "refunds of"
  pos_shifts }o..|| cat_terminals : "terminal_ulid"
  pos_sales }o..|| cat_profile_versions : "profile_ulid+version"

  %% Payroll
  pay_periods ||--o| pay_runs : "paid in"
  pay_rule_sets ||--o{ pay_runs : governs
  pay_runs ||--o{ pay_entries : contains
  pay_entries ||--o{ pay_entry_lines : itemizes
  pay_entries ||--o| pay_payslips : publishes
  pay_loans ||--o{ pay_loan_ledger : posts
  pay_entries ||--o{ pay_loan_ledger : "deducted in"
  pay_entries }o..|| hr_employees : "employee_ulid"
  pay_loans }o..|| hr_employees : "employee_ulid"

  %% Reporting / Privacy
  rpt_access_reviews ||--o{ rpt_access_review_items : covers
  prv_dsars ||--o{ prv_dsar_events : timeline
  prv_incidents ||--o{ prv_incident_events : timeline
```

## 6. Table catalogue

Format: `column  type  [UQ]  — note`. `?` = nullable. Each table lists its owner
module and the spec that creates it.

### 6.1 Platform, Audit, Settings (spec 04, 06)

```
aud_logs — Audit · spec 04 · APPEND-ONLY
  id               PK
  ulid             ULID
  occurred_at      TS
  actor_user_ulid  XREF?            — null for system/anonymous (e.g. failed login of unknown user)
  actor_role       CODE(64)?        — role codes at the time, comma-separated
  action           CODE(64)         — e.g. employee.updated, auth.login_failed
  subject_type     CODE(64)?
  subject_ulid     CODE(26)?
  outcome          ENUM{success,denied,failed}
  ip               IP?
  user_agent       UA?
  terminal_ulid    XREF?
  trace_id         CODE(26)?
  reason           STR(500)?
  changes          JSON?            — redacted {before:{}, after:{}}
  prev_hash        HASH
  hash             HASH  UQ
  idx (occurred_at) · idx (actor_user_ulid, occurred_at) · idx (subject_type, subject_ulid) · idx (action, occurred_at)

aud_chain_head — Audit · spec 04 · single row (id = 1)
  id               TINYINT UNSIGNED PRIMARY KEY  CHECK (id = 1)
  last_log_id      BIGINT UNSIGNED
  last_hash        HASH             — locked FOR UPDATE on every audit insert to serialize the chain

sys_settings — Settings · spec 04
  id               PK
  group            CODE(32)
  key              CODE(64)
  value            JSON
  version          VER
  updated_by       XREF?
  updated_at       TS
  uq (group, key)

sys_idempotency_keys — platform (Shared) · spec 04
  id               PK
  idem_key         CODE(64)
  user_ulid        XREF
  method           CODE(8)
  path             STR(255)
  request_hash     HASH
  response_status  SMALL
  response_body    JSON             — never contains secrets or SPI
  created_at       TS
  uq (user_ulid, idem_key) · idx (created_at) — purged after 24 h

sys_privacy_notices — Settings · spec 06
  id               PK
  version          INT  UQ
  body_md          TEXT
  published_at     TS
  published_by     XREF

framework tables — Laravel defaults · spec 04
  sessions (id, user_id → stores iam_users.id, ip_address, user_agent, payload, last_activity)
  cache, cache_locks, jobs, job_batches, failed_jobs, migrations
```

### 6.2 Identity (spec 05)

```
iam_users
  id                   PK
  ulid                 ULID
  username             CODE(32)  UQ   — lowercase [a-z0-9._-]{3,32}
  email_enc            ENC?
  email_bidx           BIDX?  UQ      — normalized lowercase email
  display_name         STR(100)      — editable by the user (self-service)
  avatar_key           STR(255)?      — private object key prefix for the user's own picture (96/256 px WebP)
  password_hash        CODE(255)      — Argon2id
  status               ENUM{active,disabled}
  must_change_password BOOL
  failed_attempts      SMALL DEFAULT 0
  locked_until         TS?
  last_login_at        TS?
  employee_ulid        XREF?  UQ      — one account per employee
  created_by           XREF?
  version              VER
  STAMPS
  idx (status, last_login_at)

iam_roles
  id               PK
  code             CODE(32)  UQ       — SUPER_ADMIN, ADMIN, HR, ACCOUNTING, CASHIER, EMPLOYEE
  name             STR(64)
  is_privileged    BOOL
  requires_mfa     BOOL

iam_permissions
  id               PK
  code             CODE(64)  UQ       — e.g. employees.read_sensitive
  module           CODE(32)
  description      STR(255)

iam_role_permissions
  role_id          FK→iam_roles CASCADE
  permission_id    FK→iam_permissions CASCADE
  PRIMARY KEY (role_id, permission_id)

iam_user_roles
  user_id          FK→iam_users CASCADE
  role_id          FK→iam_roles
  granted_by       XREF?
  granted_at       TS
  reason           STR(500)?
  PRIMARY KEY (user_id, role_id) · idx (role_id)

iam_mfa
  user_id          FK→iam_users CASCADE  PRIMARY KEY
  secret_enc       ENC
  confirmed_at     TS?
  last_used_step   BIGINT UNSIGNED?   — TOTP replay protection

iam_recovery_codes
  id               PK
  user_id          FK→iam_users CASCADE
  code_hash        CODE(255)          — Argon2id/bcrypt hash
  used_at          TS?
  idx (user_id)

iam_password_resets
  id               PK
  user_id          FK→iam_users CASCADE
  token_hash       HASH  UQ
  expires_at       TS
  used_at          TS?
  created_at       TS

iam_trusted_devices — "remember this device" for the MFA step
  id               PK
  user_id          FK→iam_users CASCADE
  token_hash       HASH  UQ           — SHA-256 of the random 256-bit cookie token
  expires_at       TS                 — 30 days after trust; at most 10 rows per user
  last_used_at     TS?
  created_at       TS
  idx (user_id, expires_at)

iam_login_attempts — retention 90 days
  id               PK
  username_hash    HASH               — SHA-256 of the attempted username (no raw value)
  ip               IP
  succeeded        BOOL
  attempted_at     TS
  idx (username_hash, attempted_at) · idx (ip, attempted_at)
```

### 6.3 Employees (spec 07)

```
hr_departments
  id PK · ulid ULID · code CODE(16) UQ · name STR(100) · active BOOL DEFAULT 1 · STAMPS

hr_positions
  id PK · ulid ULID · code CODE(16) UQ · title STR(100) · department_id FK→hr_departments? · active BOOL DEFAULT 1 · STAMPS

hr_employee_sequences
  year             SMALL PRIMARY KEY
  last_seq         INT DEFAULT 0      — locked FOR UPDATE when issuing employee_no

hr_employees
  id                        PK
  ulid                      ULID
  employee_no               CODE(20)  UQ      — immutable, e.g. EMP-2026-0001
  first_name                STR(100)
  middle_name               STR(100)?
  surname                   STR(100)
  suffix                    STR(10)?
  birthdate_enc             ENC               — SPI
  sex                       ENUM{male,female}
  civil_status              ENUM{single,married,widowed,separated}
  dependents                SMALL DEFAULT 0   CHECK ≤ 20
  contact_enc               ENC?              — JSON: mobile, email, street, barangay
  city                      STR(100)?         — plain for filtering (Internal)
  province                  STR(100)?
  zip_code                  CODE(10)?
  sss_enc                   ENC?   · sss_bidx BIDX? UQ
  tin_enc                   ENC?   · tin_bidx BIDX? UQ
  philhealth_enc            ENC?
  pagibig_enc               ENC?
  department_id             FK→hr_departments
  position_id               FK→hr_positions
  employment_status         ENUM{regular,probationary,contractual,part_time,project}
  date_hired                DATE
  date_separated            DATE?             CHECK (date_separated IS NULL OR date_separated >= date_hired)
  separation_reason         STR(255)?
  status                    ENUM{active,separated,anonymized}
  blocked_at                TS?               -- spec 12: hidden from HR screens until retention ends
  basic_rate_centavos       MONEY+
  honorarium_rate_centavos  MONEY+
  other_rate_centavos       MONEY+
  default_basic_hours_x100  HRS
  payroll_group             CODE(32) DEFAULT 'SEMI_MONTHLY'   — SEMI_MONTHLY or MONTHLY
  bank_name                 STR(100)?
  bank_account_enc          ENC?
  emergency_enc             ENC?              — JSON: name, relationship, phone
  education_enc             ENC?
  photo_key                 STR(255)?         — S3 object key (private)
  photo_consent_at          TS?               CHECK (photo_key IS NULL OR photo_consent_at IS NOT NULL)
  created_by                XREF?
  version                   VER
  STAMPS
  idx (status, department_id) · idx (surname, first_name) · idx (position_id) · idx (payroll_group, status) · idx (province, city)
```

### 6.4 Catalog (spec 08)

```
cat_products
  id                    PK
  ulid                  ULID
  type                  ENUM{item,bundle}
  sku                   CODE(40)  UQ
  barcode               CODE(64)?  UQ
  name                  STR(150)
  description           STR(500)?
  image_key             STR(255)?
  base_price_centavos   MONEY+           CHECK (base_price_centavos > 0)
  bundle_discount_ppm   RATE?            CHECK (type = 'bundle' OR bundle_discount_ppm IS NULL)
  discount_eligible     BOOL DEFAULT 1
  active                BOOL DEFAULT 1
  version               VER
  STAMPS
  idx (active, type) · idx (name)   — search uses prefix LIKE on name/sku; no FULLTEXT

cat_bundle_components
  bundle_id    FK→cat_products CASCADE
  product_id   FK→cat_products
  qty          QTY
  PRIMARY KEY (bundle_id, product_id) · idx (product_id)

cat_modifier_groups
  id PK · ulid ULID · product_id FK→cat_products CASCADE · name STR(64)
  min_select SMALL DEFAULT 0 · max_select SMALL DEFAULT 1   CHECK (max_select >= min_select AND max_select >= 1)
  sort SMALL DEFAULT 0 · idx (product_id, sort)

cat_modifier_options
  id PK · ulid ULID · group_id FK→cat_modifier_groups CASCADE · name STR(64)
  price_delta_centavos MONEY+ · sort SMALL DEFAULT 0 · active BOOL DEFAULT 1 · idx (group_id, sort)

cat_discount_types
  id                  PK
  ulid                ULID
  code                CODE(32)  UQ   — seeded: SENIOR, EMPLOYEE, REGULAR, NONE, SENIOR_PWD_STATUTORY (disabled)
  name                STR(64)
  kind                ENUM{percent_line,statutory_senior_pwd}
  rate_ppm            RATE
  requires_reference  BOOL
  active              BOOL DEFAULT 1
  version             VER
  STAMPS

cat_profiles
  id                 PK
  ulid               ULID
  slug               CODE(64)  UQ
  name               STR(100)
  theme_color        CODE(7)          — #RRGGBB, CHECK REGEXP '^#[0-9A-Fa-f]{6}$'
  logo_key           STR(255)?
  tax_mode           ENUM{none,vat_inclusive}
  vat_ppm            RATE DEFAULT 120000
  payment_methods    JSON             — ["CASH","CARD_EXTERNAL","EWALLET_EXTERNAL"]; CASH always present
  receipt_header     STR(500)?
  receipt_footer     STR(500)?
  attribute_schema   JSON             — [{key,label,type,required,options,show_on_tile,show_on_receipt}]
  status             ENUM{active,archived}
  published_version  INT?             — latest cat_profile_versions.version
  version            VER              — draft ETag
  STAMPS

cat_profile_discount_types
  profile_id        FK→cat_profiles CASCADE
  discount_type_id  FK→cat_discount_types
  PRIMARY KEY (profile_id, discount_type_id)

cat_pages
  id PK · ulid ULID · profile_id FK→cat_profiles CASCADE · name STR(64) · icon CODE(32)?
  sort SMALL DEFAULT 0 · layout JSON   — {columns 2–8, tile_size S|M|L, show_images, show_prices}
  version VER · STAMPS · idx (profile_id, sort)

cat_page_items
  id                       PK
  page_id                  FK→cat_pages CASCADE
  product_id               FK→cat_products
  position                 SMALL
  price_override_centavos  MONEY+?
  tile_color               CODE(7)?
  attributes               JSON?      — values for the profile's attribute_schema
  uq (page_id, position) · idx (product_id)

cat_profile_versions — APPEND-ONLY
  id             PK
  profile_id     FK→cat_profiles
  version        INT
  snapshot       JSON                 — full published layout (pages, items, prices, modifiers, discounts, tax, receipt, schema)
  snapshot_hash  HASH
  published_by   XREF
  published_at   TS
  note           STR(255)?
  uq (profile_id, version)

cat_terminals
  id PK · ulid ULID · code CODE(16) UQ · name STR(64) · location STR(100)? · active BOOL DEFAULT 1 · version VER · STAMPS

cat_terminal_profiles
  terminal_id  FK→cat_terminals CASCADE
  profile_id   FK→cat_profiles
  is_default   BOOL
  PRIMARY KEY (terminal_id, profile_id)
  default_key  generated: IF(is_default, terminal_id, NULL) UQ   — at most one default per terminal

cat_terminal_users
  terminal_id  FK→cat_terminals CASCADE
  user_ulid    XREF
  PRIMARY KEY (terminal_id, user_ulid) · idx (user_ulid)
```

### 6.5 Sales (spec 09)

```
pos_shifts
  id                        PK
  ulid                      ULID
  terminal_ulid             XREF
  terminal_code             CODE(16)          — snapshot
  cashier_user_ulid         XREF
  status                    ENUM{open,closed}
  opened_at                 TS
  opening_float_centavos    MONEY+
  closed_at                 TS?
  expected_cash_centavos    MONEY?
  counted_cash_centavos     MONEY+?
  variance_centavos         MONEY?
  variance_note             STR(500)?
  variance_authorized_by    XREF?
  closed_by                 XREF?             — a supervisor who closed another cashier's abandoned shift
  open_terminal_key         generated: IF(status='open', terminal_ulid, NULL)      UQ
  open_cashier_key          generated: IF(status='open', cashier_user_ulid, NULL)  UQ
  version                   VER
  idx (terminal_ulid, opened_at) · idx (cashier_user_ulid, opened_at)

pos_cash_movements
  id PK · shift_id FK→pos_shifts · type ENUM{sale_in,change_out,refund_out,paid_in,paid_out,void_out}
  amount_centavos MONEY+ · sale_id FK→pos_sales? · reason STR(255)? · created_by XREF · occurred_at TS
  idx (shift_id, occurred_at)

pos_cash_counts
  shift_id FK→pos_shifts CASCADE · denomination_centavos BIGINT UNSIGNED · count INT
  PRIMARY KEY (shift_id, denomination_centavos)   — ₱1000, 500, 200, 100, 50, 20 (bills and coins share one count), 10, 5, 1, ₱0.25

pos_readings
  id PK · ulid ULID · shift_id FK→pos_shifts · type ENUM{X,Z} · data JSON · generated_by XREF · generated_at TS
  z_key generated: IF(type='Z', shift_id, NULL) UQ   — one Z per shift

pos_receipt_counters
  terminal_ulid  XREF PRIMARY KEY
  last_seq       BIGINT UNSIGNED DEFAULT 0   — advanced by one atomic upsert with LAST_INSERT_ID inside the sale transaction

pos_sales
  id                          PK
  ulid                        ULID
  receipt_no                  CODE(32)  UQ    — {terminal_code}-{seq:8}
  terminal_ulid               XREF
  terminal_code               CODE(16)        — snapshot
  shift_id                    FK→pos_shifts
  cashier_user_ulid           XREF
  cashier_name                STR(100)        — snapshot
  profile_ulid                XREF
  profile_name                STR(100)        — snapshot
  profile_version             INT
  tax_mode                    ENUM{none,vat_inclusive}
  vat_ppm                     RATE
  total_qty                   INT
  gross_total_centavos        MONEY+
  discount_total_centavos     MONEY+
  amount_due_centavos         MONEY+
  vatable_sales_centavos      MONEY+
  vat_amount_centavos         MONEY+
  vat_exempt_sales_centavos   MONEY+
  paid_total_centavos         MONEY+
  change_centavos             MONEY+
  status                      ENUM{completed,voided,partially_refunded,refunded}
  completed_at                TS
  voided_at                   TS?
  void_reason                 STR(255)?
  void_authorized_by          XREF?
  CHECK (amount_due_centavos = gross_total_centavos - discount_total_centavos)
  CHECK (change_centavos = paid_total_centavos - amount_due_centavos)
  idx (completed_at) · idx (terminal_ulid, completed_at) · idx (cashier_user_ulid, completed_at) · idx (shift_id) · idx (profile_ulid, completed_at) · idx (status, completed_at)

pos_sale_lines
  id                        PK
  sale_id                   FK→pos_sales
  line_no                   SMALL
  product_ulid              XREF
  sku                       CODE(40)        — snapshot
  name                      STR(150)        — snapshot
  page_name                 STR(64)?        — snapshot (for "sales by subpage")
  attributes                JSON?           — snapshot of attributes shown on receipt
  unit_price_centavos       MONEY+
  qty                       QTY
  line_gross_centavos       MONEY+
  discount_code             CODE(32)?
  discount_kind             ENUM{none,percent_line,bundle,statutory_senior_pwd}
  discount_rate_ppm         RATE DEFAULT 0
  discount_centavos         MONEY+
  line_net_centavos         MONEY+
  vat_exempt                BOOL
  discount_reference_enc    ENC?            — senior/PWD ID no. (SPI)
  refunded_qty              INT DEFAULT 0   CHECK (refunded_qty <= qty)
  CHECK (line_gross_centavos = unit_price_centavos * qty)
  CHECK (line_net_centavos = line_gross_centavos - discount_centavos)
  uq (sale_id, line_no) · idx (product_ulid) · idx (discount_code)

pos_sale_line_modifiers
  line_id FK→pos_sale_lines CASCADE · option_ulid XREF · name STR(64) · price_delta_centavos MONEY+
  PRIMARY KEY (line_id, option_ulid)

pos_payments
  id               PK
  sale_id          FK→pos_sales
  method           ENUM{CASH,CARD_EXTERNAL,EWALLET_EXTERNAL}
  amount_centavos  MONEY+  CHECK (amount_centavos > 0)
  provider         STR(32)?
  reference_no     CODE(40)?
  card_brand       CODE(16)?
  card_last4       CHAR(4) CHARACTER SET ascii?   CHECK REGEXP '^[0-9]{4}$'
  — PCI-01: no other card data columns may ever be added (schema-lint test)
  idx (sale_id) · idx (method)

pos_refunds
  id PK · ulid ULID · sale_id FK→pos_sales · shift_id FK→pos_shifts
  method ENUM{CASH,CARD_EXTERNAL,EWALLET_EXTERNAL} · reference_no CODE(40)?
  amount_centavos MONEY+ · reason STR(255) · authorized_by XREF · created_by XREF · refunded_at TS
  idx (sale_id) · idx (refunded_at)

pos_refund_lines
  refund_id FK→pos_refunds CASCADE · sale_line_id FK→pos_sale_lines · qty QTY · amount_centavos MONEY+
  PRIMARY KEY (refund_id, sale_line_id)

pos_authorizations
  id PK · ulid ULID · supervisor_user_ulid XREF · action ENUM{void,refund,variance}
  sale_id FK→pos_sales? · shift_id FK→pos_shifts? · terminal_ulid XREF · expires_at TS · used_at TS? · created_at TS
  idx (expires_at)
```

### 6.6 Payroll (spec 10)

```
pay_rule_sets
  id PK · ulid ULID · code CODE(32) · version INT · name STR(100)
  definition JSON                    — validated against the rule-set JSON schema (10 §2.2)
  status ENUM{draft,active,retired} · effective_from DATE?
  created_by XREF · activated_by XREF? · activated_at TS? · row_version VER (ETag; `version` above is the rule-set version) · STAMPS
  uq (code, version) · idx (status, effective_from)

pay_periods
  id PK · ulid ULID · payroll_group CODE(32) · code CODE(16)   — semi-monthly 2026-11-A / 2026-11-B; monthly 2026-11
  start_date DATE · end_date DATE · pay_date DATE · cutoff_index TINYINT UNSIGNED CHECK IN (1,2)   — monthly periods use 1
  CHECK (end_date >= start_date)
  uq (payroll_group, code) · idx (payroll_group, start_date)

pay_runs
  id                         PK
  ulid                       ULID
  period_id                  FK→pay_periods   UQ   — one regular run per period
  payroll_group              CODE(32)
  rule_set_id                FK→pay_rule_sets
  rule_set_override_reason   STR(255)?
  status                     ENUM{draft,computed,submitted,approved,released}
  headcount                  INT DEFAULT 0
  gross_centavos             MONEY+
  deductions_centavos        MONEY+
  net_centavos               MONEY
  created_by XREF · submitted_by XREF? · submitted_at TS? · approved_by XREF? · approved_at TS?
  rejected_reason            STR(500)?
  released_by XREF? · released_at TS?
  version                    VER
  STAMPS
  idx (status)

pay_entries
  id                            PK
  ulid                          ULID
  run_id                        FK→pay_runs
  employee_ulid                 XREF
  employee_no                   CODE(20)     — snapshot
  employee_name                 STR(200)     — snapshot
  department_name               STR(100)     — snapshot
  position_title                STR(100)     — snapshot
  basic_rate_centavos           MONEY+
  basic_hours_x100              HRS
  honorarium_rate_centavos      MONEY+
  honorarium_hours_x100         HRS
  other_rate_centavos           MONEY+
  other_hours_x100              HRS
  gross_centavos                MONEY+
  sss_centavos                  MONEY+
  philhealth_centavos           MONEY+
  pagibig_centavos              MONEY+
  taxable_centavos              MONEY+
  tax_centavos                  MONEY+
  loans_centavos                MONEY+
  other_deductions_centavos     MONEY+
  total_deductions_centavos     MONEY+
  net_centavos                  MONEY
  status                        ENUM{draft,computed,error}
  warnings                      JSON?
  edited_by                     JSON         — array of user ULIDs (segregation-of-duties check)
  version                       VER
  STAMPS
  uq (run_id, employee_ulid) · idx (employee_ulid)

pay_entry_lines
  id PK · entry_id FK→pay_entries CASCADE
  kind ENUM{earning,contribution,tax,loan,savings,other,adjustment}
       — earning/contribution/tax are computed and regenerated by compute; loan/savings/other/adjustment are user-entered inputs
  code CODE(32) · label STR(100) · quantity_x100 HRS? · rate_centavos MONEY+? · amount_centavos MONEY
  loan_id FK→pay_loans? · reference_entry_ulid CODE(26)? · note STR(255)? · sort SMALL
  idx (entry_id, sort) · idx (loan_id)

pay_loans
  id PK · ulid ULID · employee_ulid XREF
  type ENUM{sss_loan,pagibig_loan,salary_loan,faculty_savings_loan,other_loan,savings_deposit}
  principal_centavos MONEY+ · amortization_centavos MONEY+ · balance_centavos MONEY+
  start_period_id FK→pay_periods · status ENUM{active,paused,closed}
  created_by XREF · version VER · STAMPS
  idx (employee_ulid, status)

pay_loan_ledger — APPEND-ONLY
  id PK · loan_id FK→pay_loans · entry_id FK→pay_entries
  amount_centavos MONEY+ · balance_after_centavos MONEY+ · posted_at TS
  uq (loan_id, entry_id)                 — release idempotency

pay_payslips
  id PK · ulid ULID · entry_id FK→pay_entries UQ · payslip_no CODE(48) UQ · employee_ulid XREF · published_at TS
  idx (employee_ulid, published_at)
```

### 6.7 Reporting (spec 11)

Projection tables are derived data: rebuildable with `reporting:rebuild` and
never edited by users. Money columns follow the same rules.

```
rpt_processed_events
  event_ulid CODE(26) · listener CODE(64) · processed_at TS
  PRIMARY KEY (event_ulid, listener)      — the ULID of the fact (sale, refund, pay entry), shared by listeners and rebuilds

rpt_sales_daily
  date DATE · terminal_ulid XREF · profile_ulid XREF · cashier_user_ulid XREF
  terminal_code CODE(16) · profile_name STR(100) · cashier_name STR(100)
  sale_count INT · qty INT · gross_centavos MONEY · discount_centavos MONEY · net_centavos MONEY
  vatable_centavos MONEY · vat_centavos MONEY · vat_exempt_centavos MONEY
  void_count INT · void_centavos MONEY · refund_count INT · refund_centavos MONEY
  PRIMARY KEY (date, terminal_ulid, profile_ulid, cashier_user_ulid) · idx (profile_ulid, date) · idx (cashier_user_ulid, date)

rpt_sales_product_daily
  date DATE · terminal_ulid XREF · profile_ulid XREF · product_ulid XREF · sku CODE(40) · name STR(150) · page_name STR(64)?
  qty INT · gross_centavos MONEY · discount_centavos MONEY · net_centavos MONEY · refund_qty INT · refund_centavos MONEY
  PRIMARY KEY (date, terminal_ulid, profile_ulid, product_ulid) · idx (product_ulid, date)

rpt_sales_discount_daily
  date DATE · terminal_ulid XREF · discount_code CODE(32) · line_count INT · discount_centavos MONEY · vat_exempt_centavos MONEY
  PRIMARY KEY (date, terminal_ulid, discount_code)

rpt_sales_payment_daily
  date DATE · terminal_ulid XREF · method CODE(32) · payment_count INT · amount_centavos MONEY
  PRIMARY KEY (date, terminal_ulid, method)

rpt_payroll_entries
  entry_ulid CODE(26) PRIMARY KEY · run_ulid CODE(26) · period_code CODE(16) · pay_date DATE
  employee_ulid XREF · employee_no CODE(20) · employee_name STR(200) · department_name STR(100) · position_title STR(100)
  basic_hours_x100 HRS · honorarium_hours_x100 HRS · other_hours_x100 HRS   — for the payroll register
  gross_centavos · sss_centavos · philhealth_centavos · pagibig_centavos · taxable_centavos · tax_centavos
  loans_centavos · other_deductions_centavos · total_deductions_centavos · net_centavos   (all MONEY)
  idx (pay_date) · idx (employee_ulid, pay_date) · idx (run_ulid)

rpt_headcount_daily
  date DATE · department_ulid XREF · status CODE(16) · headcount INT · hires INT · separations INT
  PRIMARY KEY (date, department_ulid, status)

rpt_exports
  id PK · ulid ULID · user_ulid XREF · report CODE(64) · params JSON · format ENUM{csv,pdf,zip}
  reason STR(255) · status ENUM{queued,running,ready,failed,expired} · row_count INT?
  file_key STR(255)? · error STR(255)? · expires_at TS? · STAMPS
  idx (user_ulid, created_at) · idx (status, expires_at)

rpt_access_reviews
  id PK · ulid ULID · started_by XREF · started_at TS · signed_off_by XREF? · signed_off_at TS?
  status ENUM{in_progress,signed_off} · version VER

rpt_access_review_items
  id PK · review_id FK→rpt_access_reviews CASCADE · user_ulid XREF
  snapshot JSON                — roles, MFA, last login, employee status at review time
  decision ENUM{pending,keep,change,disable} · comment STR(500)? · decided_by XREF? · decided_at TS?
  uq (review_id, user_ulid)
```

### 6.8 Privacy (specs 06, 12)

```
prv_acknowledgments — created in spec 06 (in modules/Privacy) · write-once
  user_ulid XREF · notice_version INT · acknowledged_at TS · ip IP?
  PRIMARY KEY (user_ulid, notice_version)

prv_dsars
  id PK · ulid ULID · type ENUM{access,correction,objection,erasure,withdraw_consent}
  requester_name_enc ENC · requester_contact_enc ENC
  subject_employee_ulid XREF? · subject_user_ulid XREF?
  received_at TS · due_at TS · status ENUM{received,verified,in_progress,completed,denied}
  verified_by XREF? · verified_at TS? · outcome TEXT? · legal_basis_note STR(500)? · closed_at TS?
  version VER · STAMPS · idx (status, due_at)
  CHECK (subject_employee_ulid IS NOT NULL OR subject_user_ulid IS NOT NULL)

prv_dsar_events — APPEND-ONLY
  id PK · dsar_id FK→prv_dsars CASCADE · actor_ulid XREF · action CODE(32) · note STR(500)? · occurred_at TS

prv_dsar_attachments — write-once
  id PK · ulid ULID · dsar_id FK→prv_dsars CASCADE · object_key STR(255) · media_type CODE(64)
  byte_size INT · sha256 HASH · uploaded_by XREF · uploaded_at TS

prv_retention_rules
  id PK · category CODE(48) · retain_days INT · action ENUM{anonymize,delete,archive,block}
  basis_note STR(500) · version INT · active BOOL DEFAULT 1 · updated_by XREF · updated_at TS
  uq (category, version)

prv_legal_holds
  id PK · ulid ULID · subject_type CODE(64) · subject_ulid CODE(26) · reason STR(500)
  placed_by XREF · placed_at TS · released_by XREF? · released_at TS?
  idx (subject_type, subject_ulid)

prv_disposal_log — APPEND-ONLY, contains no PI
  id PK · run_ulid CODE(26) · category CODE(48) · rule_version INT · action CODE(16) · record_count INT · dry_run BOOL · occurred_at TS

prv_consents
  id PK · employee_ulid XREF · purpose CODE(32) · given_at TS · withdrawn_at TS? · evidence JSON?
  idx (employee_ulid, purpose)

prv_incidents
  id PK · ulid ULID · title STR(200) · category CODE(32) · severity ENUM{low,medium,high,critical}
  discovered_at TS · is_personal_data_breach BOOL · npc_deadline_at TS? · npc_notified_at TS? · subjects_notified_at TS?
  est_subjects INT? · status ENUM{open,contained,closed} · closed_at TS? · root_cause TEXT? · corrective_actions TEXT?
  reported_by_note STR(200)? · systems_affected TEXT? · data_affected TEXT? · containment_actions TEXT? · lessons_learned TEXT?
  created_by XREF · version VER · STAMPS · idx (status, npc_deadline_at)

prv_incident_events — APPEND-ONLY
  id PK · incident_id FK→prv_incidents CASCADE · actor_ulid XREF · action CODE(32) · note TEXT · occurred_at TS

## 7. Database users and permissions

Passwords for these users live in SSM Parameter Store (CRY-04). The app never
connects as the RDS master user.

| User | Used by | Permissions |
|---|---|---|
| RDS master | Break-glass only (Session Manager + documented procedure) | All |
| `app_migrator` | Deploy step (`php artisan migrate`) and reference seeders (`db:seed --database=migrator`) only | DDL + DML on the app schema; no `GRANT`, no `SUPER` |
| `app_rw` | The running application (web, queue, scheduler) | **Deny by default:** `SELECT, INSERT` on every table; `UPDATE` and `DELETE` only on the tables whose rows the application changes or purges, granted table by table. The append-only and write-once tables (§4.4) and the reference tables (`iam_roles`, `iam_permissions`, `iam_role_permissions`) get no `UPDATE` or `DELETE` |
| `app_retention` | The retention/archive job only (spec 12), separate credentials | What `app_rw` has, plus `DELETE` on `aud_logs` (rows already archived to S3) |
| `app_readonly` | Investigations and ad-hoc reporting by admins | `SELECT` on everything except columns ending `_enc`, `_hash` and `password_hash` (column-level grants or views) |

The grant script lives in `infra/db/grants.sql`. It is idempotent, kept in
version control, applied by `make grants` locally and by the deploy step in AWS.
A test verifies that `app_rw` gets an error on `UPDATE aud_logs` (LOG-01) and on
every other table that must stay write-once. The same users exist locally and in
CI, so grant mistakes fail tests before they reach AWS.

## 8. Data quality jobs

- **Nightly orphan check:** for every `XREF` column listed in this document,
  verify the referenced ULID exists through the owning module's contract (in
  batches). Missing references are reported to the admin dashboard and logged
  (not auto-deleted).
- **Nightly reconciliation** (spec 11): projections vs source totals.
- **Purges:** `sys_idempotency_keys` and `rpt_exports` with their files (24 h),
  `sessions` (expired), `iam_login_attempts` (90 days), `iam_password_resets`
  (expired), `iam_trusted_devices` (expired), `pos_authorizations` (expired
  > 1 day). Each runs on its own schedule (hourly or daily) but reads its period
  from the active retention rule (`prv_retention_rules`, spec 12), so the
  retention job remains the only place that defines how long data is kept.

## 9. Migrations and change management

1. **Location and naming:** `modules/<Module>/Database/Migrations/`,
   `YYYY_MM_DD_HHMMSS_<module>_<description>.php`. A module's migrations touch
   **only** its own tables.
2. **One concern per migration.** Never edit a migration that has run in any
   shared environment; add a new one.
3. **Production is forward-only.** `down()` exists for local use and is tested
   in CI (`migrate:fresh` then `migrate:rollback` then `migrate`).
4. **Expand/contract for breaking changes** (so a code rollback never breaks;
   spec 13):
   1. expand (add the nullable column or new table),
   2. deploy code that writes both,
   3. backfill (an idempotent, batched data migration command),
   4. switch reads,
   5. contract (drop the old column) in a **later** release.
5. **Online-safe DDL:** prefer `ALGORITHM=INSTANT`/`INPLACE`; flag in PR review
   anything that needs a table copy on large tables (`pos_sales`,
   `pos_sale_lines`, `aud_logs`).
6. **Reference data seeders** (idempotent; run on every deploy as
   `app_migrator`): roles, permissions and role-permissions (`updateOrInsert` by
   code; grants are only added, never removed), rule sets (`LEGACY_2019`,
   `LEGACY_2019_TABLE`, `PH_2025`, `PH_2025_MONTHLY`), retention rules,
   settings defaults, and the privacy notice v1 (published once, only when no
   notice exists and a Super Admin can be named as publisher). The discount type
   seeder **inserts missing codes only**, so rates an admin changed are never
   reset by a deploy.
7. **Demo seeders** run **only** when `APP_ENV` is `local`, `staging` or
   `testing`, refuse production (guard + test), and are never part of
   `DatabaseSeeder`: deploys don't load them. `php artisan db:seed
   --class=DemoSeeder` loads, through the real application services and
   validation (so prices, VAT, receipt numbers, cash ledgers, pay computations
   and audit rows are genuine):
   - demo accounts with random passwords that are never shown and must be
     changed (an administrator uses the one-time password reset to sign in as
     one), linked to demo employees;
   - about 60 employees in 7 departments (a few separated), with GD-drawn avatars
     (never photos of real faces);
   - six POS profiles (Food, Books, Pizza, Filipino Kitchen, Café, Mini-mart) on
     four terminals, 75 products with CC0/public-domain photos committed under
     `backend/database/demo-photos/` (with `CREDITS.md`), drawn tiles otherwise;
   - about 60 days of trading on every terminal, with card and e-wallet
     payments, discounts, voids, partial refunds and cash movements;
   - loans and savings, released semi-monthly pay runs and one run left
     submitted for approval;
   - DSARs at every stage, a legal hold, incidents (one breach with its clock
     running), a retention dry run and an access review in progress.

   Each part checks for its own data and skips if present, so it can be re-run.
   Seeders act as demo accounts through Identity's `DemoActor` contract, which
   throws outside the console or outside local, staging and testing.
8. **Factories** per entity for tests; never produce real-looking government
   IDs (use reserved test patterns that fail checksum where one exists).

## 10. Schema lint (automated test, built in spec 04, grows with each spec)

A Pest test reads `information_schema` after `migrate:fresh` and fails if:
- a table lacks a primary key, or a non-framework table lacks the correct module prefix;
- any column uses `FLOAT`, `DOUBLE`, `DECIMAL`, `ENUM`, `SET` or `TIMESTAMP`, or a charset other than `utf8mb4`/`ascii`;
- a `*_centavos` column isn't `BIGINT`, a `*_ppm` column isn't `INT UNSIGNED`, or a `*_ulid`/`ulid` column isn't `CHAR(26) ascii_bin`;
- a foreign key column has no index;
- a foreign key points to a table with a different module prefix (cross-module FK);
- `pos_payments` contains any column beyond the allowed list (PCI-01 guard);
- a column named like `*card_number*`, `*pan*`, `*cvv*` or `*password*` (other than `password_hash`) exists anywhere;
- an `_enc` column is indexed.

## 11. Capacity estimate (fits the free-tier 20 GB)

| Data | Assumption | Growth / year |
|---|---|---|
| Sales | 3 terminals × 300 sales/day, 3 lines each | ≈ 330k sales, 1M lines ≈ **1–1.5 GB** with indexes |
| Audit | ≈ 5k events/day | ≈ 1.8M rows ≈ **1.5–2 GB** (moved to S3 after 1 year) |
| Payroll | 100 employees × 24 runs, ~15 lines each | ≈ 40k lines ≈ **< 50 MB** |
| Projections and everything else | — | **< 500 MB** |

Re-check this estimate before go-live (spec 14). Add an alarm when RDS free
storage < 2 GB (spec 13).

## 12. Table ownership and creation map

| Spec | Tables created |
|---|---|
| 04 | `aud_logs`, `aud_chain_head`, `sys_settings`, `sys_idempotency_keys`, framework tables |
| 05 | `iam_users`, `iam_roles`, `iam_permissions`, `iam_role_permissions`, `iam_user_roles`, `iam_mfa`, `iam_recovery_codes`, `iam_password_resets`, `iam_trusted_devices`, `iam_login_attempts` |
| 06 | `sys_privacy_notices`, `prv_acknowledgments` |
| 07 | `hr_departments`, `hr_positions`, `hr_employee_sequences`, `hr_employees` |
| 08 | `cat_products`, `cat_bundle_components`, `cat_modifier_groups`, `cat_modifier_options`, `cat_discount_types`, `cat_profiles`, `cat_profile_discount_types`, `cat_pages`, `cat_page_items`, `cat_profile_versions`, `cat_terminals`, `cat_terminal_profiles`, `cat_terminal_users` |
| 09 | `pos_shifts`, `pos_cash_movements`, `pos_cash_counts`, `pos_readings`, `pos_receipt_counters`, `pos_sales`, `pos_sale_lines`, `pos_sale_line_modifiers`, `pos_payments`, `pos_refunds`, `pos_refund_lines`, `pos_authorizations` |
| 10 | `pay_rule_sets`, `pay_periods`, `pay_runs`, `pay_entries`, `pay_entry_lines`, `pay_loans`, `pay_loan_ledger`, `pay_payslips` |
| 11 | `rpt_processed_events`, `rpt_sales_daily`, `rpt_sales_product_daily`, `rpt_sales_discount_daily`, `rpt_sales_payment_daily`, `rpt_payroll_entries`, `rpt_headcount_daily`, `rpt_exports`, `rpt_access_reviews`, `rpt_access_review_items` |
| 12 | `prv_dsars`, `prv_dsar_events`, `prv_dsar_attachments`, `prv_retention_rules`, `prv_legal_holds`, `prv_disposal_log`, `prv_consents`, `prv_incidents`, `prv_incident_events` |

**Total: 72 application tables** plus the Laravel framework tables.

## 13. Acceptance (checked in every build spec that adds tables)

- [ ] The new tables match §6 exactly: names, types, nullability, checks, keys and indexes.
- [ ] The schema-lint test (§10) passes.
- [ ] `migrate:fresh --seed` → `migrate:rollback` → `migrate` works locally.
- [ ] Reference seeders are idempotent (running twice changes nothing).
- [ ] Any new append-only table is added to `infra/db/grants.sql`, with a test proving `app_rw` can't update it.
