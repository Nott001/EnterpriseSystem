# Spec 08 — POS catalog and builder: report

- **Branch:** `spec/08-catalog-builder` (from `main` after PR #8). Not pushed: waiting for the owner's review.
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-08-pos-catalog-builder.md`. Built sequentially by the lead, without subagents, at the owner's request.
- **Decisions:** ADR 029 (items 1–20 from the grilling, all accepted by the owner; items 21–40 recorded during the build, for the owner's review).
- **Date:** 2026-12-01

## 1. Acceptance criteria

| # | Criterion | Status | Evidence |
|---|---|---|---|
| 1 | An admin builds a profile with 3 subpages and 12 products, validates and publishes it without code; T02 shows it on the next layout load | ✅ | `PublishingTest`: "builds a profile with 3 subpages and 12 products, validates and publishes it without code (acceptance 1)", which assigns it to T02 and reads the layout as an assigned cashier. e2e `pos-admin.spec.js` (9 projects): the Super Admin creates the profile, adds 3 subpages and 12 products through the picker, validates, publishes with step-up, and sees version 1 in the history. The UI test stops at the history because the e2e Super Admin has no `pos.sell`. |
| 2 | Draft edits after publishing do not reach the layout; the ETag changes only on publish | ✅ | `TerminalsAndLayoutTest`: "keeps draft edits out of the layout and changes the ETag only on publish (acceptance 2)", with a 304 on a matching `If-None-Match`. |
| 3 | Publish fails with path-specific problems (empty subpage list, inactive product, required modifier group without options, invalid ISBN, `SENIOR_PWD_STATUTORY` on a `none` tax-mode profile) | ✅ | `PublishingTest`: "fails publish with path-specific problems (acceptance 3)" asserts the paths `pages`, `pages.0.items.0.product_id`, `pages.0.items.1.modifier_groups.0`, `pages.0.items.2.attributes.isbn` and `discount_types.0` (`CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE`). Domain unit tests cover `PublishValidator` and the ISBN checksum. e2e: publishing an empty profile shows the problem list and moves focus to it. |
| 4 | Restoring version 3 and publishing creates version 5 | ✅ | "keeps history immutable: restoring version 3 and publishing creates version 5 (acceptance 4)". The schema test "denies app_rw UPDATE and DELETE on cat_profile_versions" proves the grant. |
| 5 | A cashier not assigned to T01 gets 403 on T01's layout (BOLA) | ✅ | "serves the layout only to assigned cashiers: BOLA (acceptance 5)" (403 `TERMINAL_NOT_ASSIGNED`). |
| 6 | Drag-and-drop reorder has a working keyboard alternative (Playwright, keyboard only) | ✅ | e2e "subpages and products reorder with the keyboard alone, and the order persists (acceptance 6)" in 9 projects: ArrowDown on a subpage handle and Enter on "Move … up" for a product, focus kept on the same control, announcement checked, order kept after reload. `reorder.test.js` covers Home, End, Escape and the move buttons. |
| 7 | Builder preview and the cashier grid use the same `pos-tile-grid` (unit-tested once, used twice) | ✅ (preview) | `pos-components.test.js` tests `pos-tile`, `pos-tile-grid` and `pos-page-tabs` once. The builder preview and the version viewer use them. The cashier grid is Spec 09's and must use the same component (ADR 029 item 17). |
| 8 | Every publish, price change and discount-rate change is audited with before and after | ✅ | "audits a price change with before and after, and needs If-Match"; "creates and edits a discount type; code and kind stay fixed" (rate before and after); "audits every publish and dispatches CatalogPublished after commit". |
| 9 | Authorization matrix extended; axe clean | ✅ | `AuthorizationMatrixTest` covers all 44 new operations for 11 roles plus 401 (an object-level 403 counts as passing the permission check, ADR 029 item 36). e2e baseline (axe WCAG 2.0–2.2 A/AA, 44 px targets, no sideways scroll) on the profiles list, the builder (pages, preview, settings, versions dialog), the product library and editor, discounts with the edit dialog, and terminals, in 9 projects. |

## 2. Controls

| Control | Status | Evidence |
|---|---|---|
| AC-02/03 Function and object level | ✅ | Every route declares `catalog.read`, `catalog.manage` or `pos.sell` (matrix test). The layout checks the terminal assignment (criterion 5). |
| AUTH-07 Step-up | ✅ | Publish needs re-auth (`REAUTH_REQUIRED` 401 without it). |
| VAL-05 Uploads | ✅ | Product images and logos: 5 MB, content sniffing, re-encoded to WebP (160 and 480 px), EXIF dropped, random keys, original not kept; nginx allows 6 MB on those routes. |
| VAL-07 Bounds | ✅ | Prices, deltas, quantities and limits from ADR 029 item 15, as request rules and DB checks. |
| Optimistic locking | ✅ | `If-Match` on products, profiles, pages, items and publish (412 stale, 428 missing). |
| LOG-01/03 Audit | ✅ | The actions in ADR 029 item 16, with before and after. Catalog holds no PI. |
| Immutability | ✅ | `cat_profile_versions` is append-only for `app_rw`; products, profiles, discount types and terminals have no DELETE grant. |

## 3. Test and analysis output (summarised)

On the final commit (`make ci-js`, `ci-openapi`, `ci-migrations` and `ci-security` as written; the `ci-php` steps run one by one with `RATE_LIMIT_API_PER_MINUTE=120`, as CI sets it, because the local php container carries the e2e value 1000):

- **PHP:** Pint clean; PHPStan level 8, no errors; Deptrac 0 violations; Pest 1157 tests, coverage 95.5 % on Domain and Application (floor 80 %). Pest runs serially locally (`app_rw` can't create parallel test databases).
- **JS (`make ci-js`):** ESLint, Prettier, `tsc`, Vitest 724 tests, build; initial JS 22.7 KB gzipped (budget 150 KB).
- **OpenAPI (`make ci-openapi`):** Spectral clean; `api:drift`: no drift across 106 operations.
- **Migrations and security:** fresh, rollback and migrate as `app_migrator`; Semgrep, Gitleaks, `composer audit` and `npm audit` clean.
- **Playwright:** `pos-admin.spec.js` passed in all 9 projects (36 of 36). The first runs found real faults, all fixed:
  - Short row links ("Cola") and reorder names were under 44 px wide.
  - The colour picker came before its text field, so the label named the picker and the text field had none.
  - Focus dropped to the page after Move up, because the builder redrew after the save.
  - Two plain links in the builder and product editor were under 24 px tall (axe `target-size`).
- **Full matrix (`make e2e`):** 513 passed, 27 skipped (layout tests for other widths), 1 failed. The failure was the existing theme toggle test at 320 × 568: the new "POS admin" group made the phone drawer's nav taller, and because the drawer's flex children could shrink, the nav overflowed onto the theme switch and took its clicks. Fixed in the shared drawer CSS (children no longer shrink; the drawer scrolls). `shell.spec.js` and `admin-shell.spec.js` then passed in the three phone projects (36 of 36). - **Final full matrix (`make e2e` on the final commit):** 512 passed, 27 skipped, 2 failed. Both failures were Spec 07's `employees.spec.js` in chromium-1920 only: the page content did not render within 5 s at the first `open()` (the shell was up, `main` empty), late in a 27-minute run. Neither test nor its pages changed in this spec, and both passed in the previous full run. Rerun three times each in chromium-1920: 6 of 6 passed. Treated as load timing, not a regression.
- An earlier full run broke before any Spec 08 test ran: `root-state.json` disappeared right after the setup project wrote it, most likely the host's `rm` in `make e2e` reaching the container late (Docker Desktop). It was stopped and run again.

## 4. Reviews

### Security review

No Critical, High or Medium findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟢 Low | A cashier who loses `pos.sell` stays in `cat_terminal_users`. | Accepted (ADR 029 item 4): the layout route still needs `pos.sell`, and the Terminals page lists only eligible users. |
| 2 | 🟢 Low | Product images and logos are readable by any `pos.sell` holder, not only cashiers of a terminal that shows them. | Accepted: menu images are not sensitive, and checking every image against assignments would cost a query per tile. |
| 3 | 🟢 Low | `PUT /catalog/terminals/{id}/profiles` and `/users` have no `If-Match`, so two admins editing at once means the last save wins. | Accepted (ADR 029 item 29): both are audited with before and after. |

**Handled well:**
- **Queries:** the Eloquent and query builder use bound parameters, with no raw SQL on user input.
- **Route parameters:** ULIDs are constrained by a regex, and version numbers must be numeric.
- **Strict FormRequests** reject unknown fields, so there is no mass assignment.
- **Prices:** `CatalogReader::priceLine` takes them from the published snapshot, never from the client.
- **Publishing:** it needs re-auth, the current ETag and a row lock, so version numbers have no gaps.
- **Images:** they are re-encoded, and their dimensions are checked before decoding (8000 px cap).
- **Layout:** the endpoint checks the assignment before it reads anything. Its ETag never exposes a draft.
- **Output:** the frontend renders all text through the escaping `html` template. The CSP keeps `style-src 'self'`, and colours are set through the CSSOM.

### Database review

No Critical, High or Medium findings.

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟢 Low | The profile, terminal and discount type lists run a few count queries per row (N+1). | Accepted: these are small admin lists (tens of rows). Batch them if a store grows past a few hundred profiles. |
| 2 | 🟢 Low | `GET /catalog/profiles/{id}/versions` is not paged. | Accepted for now: it returns small columns, never the snapshot. Add paging if a profile passes a few hundred versions. |

**Handled well:**
- **Constraints:**
  - Names follow 01b, and money is stored in integer centavos.
  - CHECK constraints cover the enums, price bounds, quantities, columns and colours.
  - A unique `(profile_id, version)` and a unique default-profile key per terminal back the business rules.
- **Foreign keys:** they cascade only from parent to draft children and restrict elsewhere. `user_ulid` is a cross-module reference with no foreign key, as 01 requires.
- **Indexes:** every foreign key is indexed, and the composite `(profile_id, sort)` / `(group_id, sort)` indexes match the ordered reads.
- **Grants:** they are least privilege and are tested.
- **Transactions:** each service call uses one transaction. Audit rows and events are written after commit.

### Accessibility review

| # | Severity | Finding | Outcome |
|---|---|---|---|
| 1 | 🟡 Major | Focus was lost after a keyboard move once the save redrew the builder (2.4.3). | **Fixed:** focus goes back to the same control of the moved row. Tested in e2e. |
| 2 | 🟡 Major | The text field for a theme or tile colour had no accessible name, because the label pointed at the colour picker (3.3.2, 4.1.2). | **Fixed:** the text field comes first and takes the label; the picker has its own name. |
| 3 | 🟢 Minor | Short row links, reorder names and two plain links were under the 44 px target size. | **Fixed** (shared `.table__link` and `.reorder__name` minimum width; the links became ghost buttons or were moved into a sentence). |
| 4 | 🟡 Major | On a 320 × 568 phone the drawer's nav, now longer, overlapped the theme switch, so it could not be tapped (2.5.8, 1.4.10). | **Fixed** in the shared drawer CSS; the phone shell tests pass. |
| 5 | 🟢 Minor | Firefox crashes under axe when card sections use `aria-labelledby`. | **Fixed:** removed from the builder's cards and the user account extension sections. The guard test now lists the builder and the product editor. |

**Handled well:**
- **Reorder handles** are named with their position and the keys to use. Each move is announced in a live region.
- **Tiles** use `aria-disabled` with a note instead of `disabled`, so they stay focusable. The page tabs are toggle chips with `aria-pressed` and arrow-key movement.
- **Problems list:** when publishing fails, focus moves to the list, which names each path in words.
- **Contrast:** colour fields enforce 4.5:1 against white.
- **Small screens:** the builder stacks into one column, and tables become cards on phones.

**Not done:** a screen reader pass with VoiceOver or NVDA.

## 5. STRIDE: new surface

| Threat | Where | Mitigation |
|---|---|---|
| Spoofing | Publish, layout | Session auth; step-up on publish; `pos.sell` plus assignment on the layout. |
| Tampering | Drafts, prices, discount rates | `If-Match`; strict requests; prices taken only from the published snapshot; snapshots append-only. |
| Repudiation | Publish, price and rate changes, assignments | Audited with actor, before and after; snapshots record `published_by` and the note. |
| Information disclosure | Layout, images, drafts | Layout only for assigned cashiers; drafts never reach the layout; images on a private disk behind permissions. |
| Denial of service | Uploads, large profiles | 5 MB and 8000 px caps; upload throttle; limits on pages, items, groups, options and components. |
| Elevation of privilege | Builder, terminals | `catalog.manage` on every write (matrix); a read-only builder for `catalog.read`; only eligible users can be assigned. |

## 6. Known limitations

- The owner needs to confirm ADR 029 item 21: the discount type seeder only inserts missing codes, which deviates from 01b's `updateOrInsert`.
- No screen reader pass yet.
- Images use the local S3 stand-in. The real bucket comes with Spec 13.
- `/auth/me` keeps `terminal: null` until Spec 09 binds a terminal to the session (ADR 029 item 2).

## 7. Deviations from the plan or the specs

- **Build decisions:** ADR 029 items 21–40.
- **Endpoints added** beyond Spec 08 §5:
  - eligible users;
  - per-profile product attributes;
  - the image and logo endpoints and unarchive, which the grilling already agreed.
- **The authorization matrix harness** now fills `{version}` with `1`, and it accepts object-level 403 codes.
- **Fixes to shared pieces:**
  - User Accounts extension renderers.
  - The `problems` field on `ApiError`.
  - A minimum width on `.table__link`.
  - A round-trip fix in `AttributeSchema`: `max_length` is now null for fields that are not text.

## 8. What later specs need

- **Spec 09 (POS selling):**
  - Load the layout with `GET /pos/terminals/{id}/layout`, using `If-None-Match`.
  - Price every line with `CatalogReader::priceLine()` against the **version the terminal loaded**. Never price from the client.
  - Read rates with `discountType()`. The snapshot carries the rates of its own version.
  - Render the cashier grid with `pos-tile-grid`, `pos-tile` and `pos-page-tabs` (criterion 7).
  - Bind the terminal to the session and fill `/auth/me`'s `terminal`, using `terminalsForUser()`.
  - Listen for `CatalogPublished` to tell open terminals there is a new version.
- **Spec 11 (Reports):** snapshot hashes and version numbers identify the menu a sale used.
- **Spec 13 (AWS):** the catalog images bucket and its lifecycle rules.
