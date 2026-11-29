# 08 — POS Catalog & Builder (admin-editable, dynamic POS)

| | |
|---|---|
| **Kind** | Build |
| **Requires** | 06 |
| **Modules touched** | Catalog (new), Identity (terminal assignment slot), Audit, frontend |
| **Controls** | AC-02/03, VAL-05/07, LOG-03, AUTH-07 |

## 1. Goal

Let an admin set up **any kind of store** without code: create POS **profiles**
(Food, Books, Pizza, Seafood…), give each one **subpages** (tabs), place
**products and bundles** on them, define **custom product fields**, configure
**discount types**, and **publish** the result to **terminals**. The cashier POS
page (spec 09) renders whatever is published.

This replaces the old app's fixed `name1…name20 / price1…price20 / pic1…pic20`
tables, which hard-limited each POS to 20 items.

## 2. Concepts and rules

| Concept | Description |
|---|---|
| **Product library** | Global list of sellable items: `sku` (unique), name, description, image, `base_price_centavos`, `discount_eligible` (default true), `active`, `custom_attributes` (JSON, validated against the schema of each profile it appears on), optional `barcode`. One product can appear on several profiles |
| **Modifier groups** | Optional per product, e.g. *Size* (required, pick 1): Small +₱0, Medium +₱20, Large +₱40; *Add-ons* (optional, pick 0–3). Each option has a `price_delta_centavos` (≥ 0) |
| **Bundle** | Product of type `bundle`: `price_centavos`, `bundle_discount_ppm` (e.g. 20% = 200000), component list (product, qty) shown on receipts. Legacy seeds: **Family Double Bucket ₱1,000.00 @ 20%** and **Double Bucket ₱1,299.00 @ 15%**. Bundles are not eligible for customer discounts unless `discount_eligible` is set |
| **POS profile** | Name, slug, theme color (contrast-checked against text ≥ 4.5:1), logo, **tax mode** (`none` default, or `vat_inclusive` with `vat_ppm` default 120000), allowed **discount types**, allowed **payment methods** (Cash always; Card-External, E-wallet-External optional), receipt header/footer, **custom attribute schema** (fields shown on tiles/receipts, e.g. Books: Author (text), ISBN (text, pattern); Food: Spicy level (select)) |
| **Subpage** | Belongs to a profile: name, icon, sort order, layout (`columns` 2–8, `tile_size` S/M/L, `show_images`, `show_prices`) |
| **Page item** | Places a product or bundle on a subpage at a position, with an optional **price override** for this profile and an optional tile color |
| **Discount type** | `code`, `name`, `kind` (`percent_line` or `statutory_senior_pwd`), `rate_ppm`, `requires_reference` (captures an ID/reference no. at sale; stored encrypted), `active`. Legacy seeds: **SENIOR 30%, EMPLOYEE 15%, REGULAR 10%, NONE 0%** (all `percent_line`). Also seeded **disabled**: `SENIOR_PWD_STATUTORY` (20% on the VAT-exclusive price + VAT exemption, `requires_reference` true), usable only on `vat_inclusive` profiles |
| **Terminal** | `code` (e.g. `T01`), name, location, active, assigned profiles (≥ 1; one is the default) and assigned cashiers/supervisors (users with `pos.sell` / `pos.authorize`) |
| **Draft and publish** | All edits change the **draft**. **Publish** validates the profile and writes an immutable **version snapshot** (JSON) with a monotonically increasing version number. Terminals always load the latest published version. Editing never disrupts a cashier mid-sale. Sales store item snapshots (spec 09), so old receipts and reports never change |

**Publish validation**
- At least one subpage.
- Every page item references an active product.
- Prices > 0.
- Every required modifier group has at least one option.
- Custom attribute values are valid against the schema.
- Discount types are compatible with the tax mode.
- Theme contrast passes.

Failures come back as 422 with a list of problems (path + message), shown inline
in the builder.

**Price authority:** the cashier UI shows prices from the snapshot, but **the
server prices every sale from the snapshot version the sale references**
(spec 09). Client-sent prices are ignored (VAL-07).

## 3. Pages (all under `/pos-admin`, `catalog.manage`; Auditor read-only)

1. **Profiles list:** name, status (draft changes pending? last published
   version/date), terminals using it. Actions: new, duplicate (deep copy of draft
   pages and items), archive.
2. **Profile builder** (`/pos-admin/profiles/:id`), the main screen:
   - **Left:** subpage list (add, rename, reorder by drag *and* keyboard
     buttons, delete).
   - **Center:** the tile grid for the selected subpage. Add products/bundles
     from a searchable library drawer; drag to reorder (keyboard alternative:
     move up/down/left/right); per-tile price override and color.
   - **Right:** profile settings tabs: General (name, theme, logo), Tax &
     Discounts, Payments, Receipt, Custom fields (schema editor: key, label,
     type text/number/select/boolean, required, options, show on tile/receipt).
   - **Preview** toggle renders the subpage with the **same components** the
     cashier POS uses (shared `pos-tile-grid` component), so what you see is
     what cashiers get.
   - Top bar: "Unpublished changes" badge, **Validate**, **Publish** (re-auth +
     optional note), version history (list of versions, view snapshot read-only,
     **restore as draft**).
3. **Product library** (`/pos-admin/products`): table with search/filters
   (active, type, profile usage). Product editor: basics, image (VAL-05;
   generates 160 px and 480 px WebP thumbnails), modifiers, bundle components,
   custom attributes per profile it is used on.
4. **Discount types** (`/pos-admin/discounts`): list and edit. Rate changes
   apply to profiles only after their next publish (the snapshot carries the
   rates).
5. **Terminals** (`/pos-admin/terminals`): CRUD, assign profiles (default
   marked), assign cashiers/supervisors.
   - Also appears as a **section on the User Accounts page** through the
     extension slot from spec 05: "Terminals this user can operate".

## 4. Data

> Column-level definitions (types, nullability, checks, indexes) are in **`01b-database-standard.md` §6**, which wins on any difference.

| Table | Key columns |
|---|---|
| `cat_products` | `id`, `ulid`, `type` (item/bundle), `sku` UNIQUE, `barcode` UNIQUE NULL, `name`, `description`, `image_key`, `base_price_centavos`, `bundle_discount_ppm` NULL, `discount_eligible`, `active`, `version`, timestamps |
| `cat_bundle_components` | `bundle_id`, `product_id`, `qty` |
| `cat_modifier_groups` | `id`, `product_id`, `name`, `min_select`, `max_select`, `sort` |
| `cat_modifier_options` | `id`, `group_id`, `name`, `price_delta_centavos`, `sort`, `active` |
| `cat_profiles` | `id`, `ulid`, `slug` UNIQUE, `name`, `theme_color`, `logo_key`, `tax_mode`, `vat_ppm`, `payment_methods` JSON, `receipt_header`, `receipt_footer`, `attribute_schema` JSON, `status` (active/archived), `draft_version` (ETag), `published_version` INT NULL |
| `cat_profile_discount_types` | `profile_id`, `discount_type_id` |
| `cat_pages` | `id`, `ulid`, `profile_id`, `name`, `icon`, `sort`, `layout` JSON |
| `cat_page_items` | `id`, `page_id`, `product_id`, `position`, `price_override_centavos` NULL, `tile_color` NULL, `attributes` JSON (profile-specific custom values) |
| `cat_discount_types` | `id`, `ulid`, `code` UNIQUE, `name`, `kind`, `rate_ppm`, `requires_reference`, `active` |
| `cat_profile_versions` | `id`, `profile_id`, `version` (unique together), `snapshot` JSON (full layout incl. prices, modifiers, discounts, tax mode, receipt text, attribute schema), `snapshot_hash`, `published_by`, `published_at`, `note` |
| `cat_terminals` | `id`, `ulid`, `code` UNIQUE, `name`, `location`, `active` *(owned by Catalog; Sales stores `terminal_ulid` and reads terminals via `CatalogReader`)* |
| `cat_terminal_profiles` | `terminal_id`, `profile_id`, `is_default` (at most one default per terminal) |
| `cat_terminal_users` | `terminal_id`, `user_ulid` (cross-module ULID) |

## 5. Endpoints

| Method | Path | Permission |
|---|---|---|
| GET / POST | `/catalog/products` | `catalog.manage` (Auditor GET) |
| GET / PATCH / DELETE | `/catalog/products/{id}` (DELETE = archive if used in any version) | `catalog.manage` · `If-Match` |
| POST | `/catalog/products/{id}/image` | `catalog.manage` |
| PUT | `/catalog/products/{id}/modifiers` | `catalog.manage` · `If-Match` |
| PUT | `/catalog/products/{id}/components` | `catalog.manage` · bundles only |
| GET / POST | `/catalog/profiles` | `catalog.manage` |
| GET / PATCH | `/catalog/profiles/{id}` | `catalog.manage` · `If-Match` |
| POST | `/catalog/profiles/{id}/duplicate` · `/archive` | `catalog.manage` |
| GET / POST | `/catalog/profiles/{id}/pages` | `catalog.manage` |
| PATCH / DELETE | `/catalog/pages/{id}` | `catalog.manage` · `If-Match` |
| PUT | `/catalog/profiles/{id}/pages/order` | `catalog.manage` · body `{page_ids[]}` |
| PUT | `/catalog/pages/{id}/items` | `catalog.manage` · full replace of placements, `If-Match` |
| POST | `/catalog/profiles/{id}/validate` | `catalog.manage` → `{valid, problems[]}` |
| POST | `/catalog/profiles/{id}/publish` | `catalog.manage` + re-auth → new version |
| GET | `/catalog/profiles/{id}/versions` · `/versions/{v}` | `catalog.manage` |
| POST | `/catalog/profiles/{id}/versions/{v}/restore` | `catalog.manage` (restores as draft) |
| GET / POST / PATCH | `/catalog/discount-types` (+`/{id}`) | `catalog.manage` |
| GET / POST / PATCH | `/catalog/terminals` (+`/{id}`) | `catalog.manage` |
| PUT | `/catalog/terminals/{id}/profiles` · `/users` | `catalog.manage` |
| GET | `/pos/terminals/{id}/layout` | `pos.sell` **and assigned to the terminal** (AC-03) → published snapshots of the terminal's profiles, with `ETag`; `304` on `If-None-Match` |

**Contract `CatalogReader`:** `layoutForTerminal(terminalId)`,
`priceLine(profileVersionId, productId, modifierOptionIds[]): PricedItem`
(throws if the item isn't in that version), `discountType(profileVersionId, code)`,
`terminal(terminalId)`, `terminalsForUser(userId)`.

**Domain error codes:** `CATALOG_PUBLISH_INVALID`, `CATALOG_SKU_TAKEN`,
`CATALOG_PRODUCT_IN_USE`, `CATALOG_DISCOUNT_INCOMPATIBLE_TAX_MODE`,
`CATALOG_THEME_CONTRAST`, `TERMINAL_NOT_ASSIGNED`.

## 6. Seed / demo data (local and staging only)

- Profile **"Food"**: subpages Meals, Drinks, Bundles, using the old app's menu
  (e.g. Breakfast Meal A ₱91.30, Double Value Meal A ₱191.00, Pasta Meal ₱98.00,
  Family Combo Meal A ₱999.00) and the two legacy bundles.
- Profile **"Books"**: custom fields Author and ISBN; subpages Fiction,
  Non-fiction.
- Profile **"Pizza"**: product with a Size modifier (S +0 / M +₱80 / L +₱120).
- Terminals T01 (Food default), T02 (Books, Pizza).

## 7. Acceptance criteria

- [ ] An admin builds a new profile with 3 subpages and 12 products, validates, and publishes, with no code change; T02 shows it on next layout load.
- [ ] Draft edits after publishing are **not** visible in `/pos/terminals/{id}/layout` until the next publish; the ETag changes only on publish.
- [ ] Publish fails with path-specific problems for: an empty subpage list, an inactive product placed, a required modifier group without options, an invalid ISBN attribute, `SENIOR_PWD_STATUTORY` on a `none` tax-mode profile.
- [ ] Restoring version 3 as draft and publishing creates version 5 (history is immutable).
- [ ] A cashier not assigned to T01 gets 403 on T01's layout (BOLA test).
- [ ] Drag-and-drop reorder has a working keyboard alternative (Playwright test with keyboard only).
- [ ] Builder preview and the cashier grid use the same `pos-tile-grid` component (unit-tested once, used twice).
- [ ] Every publish, price change and discount-rate change is audited with before/after.
- [ ] Authorization matrix extended; axe-core clean.

## 8. Provides

- `CatalogReader` contract (layouts, server-side line pricing by snapshot version, discount types, terminals)
- `pos-tile-grid`, `pos-tile`, `pos-page-tabs` components (reused by spec 09)
- Terminal ↔ user assignments (used for the cashier's terminal context at login)
