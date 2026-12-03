# ADR 039: More demo data, and product photos from the web

- **Status:** Accepted (2026-12-03). The owner asked for "a lot of sample data, every possible data that can be saved",
  with real photos for the products taken from the web.
- **Extends:** ADR 038 (staging demo data). Item 5 of ADR 038 (drawn pictures) now applies to people and the logo only.

## Context

ADR 038 gave the preview a month of trading for two terminals, 24 staff and four pay runs, with drawn product tiles.
The owner wants the preview to show every kind of record the system keeps, and photos of the products.

## Decision

1. **Product photos.** 75 photos, one per demo SKU, found through Openverse and limited to **CC0 or the Public
   Domain Mark**, so no attribution or licence fee is owed. Each is cropped to 512 × 512 JPEG (3.3 MB in all) and kept
   in `backend/database/demo-photos/` with `CREDITS.md` listing title, creator, licence and source. They are committed,
   not downloaded at seed time, so seeding needs no internet access and the result never changes. Photos with people's
   faces, brands or logos were not chosen. `CatalogDemoExtrasSeeder` uses the photo for a SKU when there is one, else
   the drawn tile, through the same image pipeline as an upload.
2. **People stay drawn.** Employee avatars remain GD drawings: a photo of a real face would be a real person's
   personal data (synthetic data only).
3. **More catalog.** `CatalogDemoMoreSeeder`: a Filipino Kitchen profile added to T01, a Café on T03 (modifiers for
   size, milk and extras) and a Mini-mart on T04 (a bundle), card and e-wallet payments, VAT-inclusive pricing, and
   the STUDENT and LOYALTY discount types. Six profiles, four terminals, 75 products.
4. **More people.** Seven more demo accounts (a second supervisor and payroll officer, two cashiers, a DPO, an IT
   admin and an administrator). 60 employees in 7 departments; four have left and are archived.
5. **More trading.** 60 days on four terminals (about 4,000 sales): weekends are busier; about a quarter of payments
   are by card or e-wallet; about one line in eight gets a discount; every fourth shift has a void, a partial refund
   and a paid-out. Voids and refunds need a supervisor's authorization, so `DemoActor` gains
   `supervisorCredentials()`: in a console process in local, staging or testing only, it accepts an active account by
   username alone, because demo passwords are never known. The seeder swaps it in and restores the real check after.
6. **More payroll.** Twelve loans and savings deposits, the July–November 2026 semi-monthly runs released, with
   overtime, honoraria, other deductions and adjustments entered by the second payroll officer (so segregation of
   duties holds), and the December A run left submitted for approval.
7. **Privacy, settings and reports.** Six data subject requests at every stage, a legal hold on a separated employee,
   three incidents (one a breach with its 72-hour clock running) and a retention dry run, by the demo DPO; company
   details and a drawn logo, filling blanks only; an access review in progress, started by the demo IT admin, that
   decides only the demo accounts.

## Consequences

- Seeding the preview takes about two minutes locally and is still run by hand
  (`docs/runbooks/server-access.md`); deploys don't load it. Each part still runs once.
- The repository grows by 3.3 MB of photos.
- The pending December run and the open access review show up as pending actions on the dashboard.
- The breach incident's 72-hour clock starts from 10 hours before seeding, so reminders follow within the day.
