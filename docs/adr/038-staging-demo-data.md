# ADR 038: Demo data for the staging preview

- **Status:** Accepted (2026-12-03). The owner asked for it, with pictures, for the preview demo on 2026-12-04.
- **Extends:** 01b §9.7 (demo data in local and staging only) and ADR 029 item 19 (the catalog demo seeder)

## Context

The preview (`APP_ENV=staging`) had only reference data and the demo catalog. A demo of the employees, POS, payroll and reports screens needs people, pictures, sales and released pay runs. Typing them in would be slow, and the charts would look thin.

## Decision

1. **`DemoSeeder`.** Running `php artisan db:seed --class=DemoSeeder --force` as the application loads, in order:
   - **demo accounts:** HR, payroll officer, approver, supervisor, three cashiers and an auditor. Each gets a random password that is never shown and must be changed; an administrator resets one to sign in as it.
   - **the demo catalog:** pictures for every product, and the demo cashiers and supervisor assigned to T01 and T02.
   - **staff:** 24 employees in 5 departments and 8 positions, each with an avatar.
   - **POS trading:** a shift a day on each terminal for 30 days, each closed with a count of the expected cash.
   - **payroll:** the October and November 2026 semi-monthly runs, released.
2. **Real services.** Every part goes through the same application services, validation and image pipeline as the screens. Prices, VAT, receipt numbers, cash ledgers and pay computations are therefore the real ones, and the audit log records them. Each module has its own seeder, so the module boundaries (Deptrac) hold. `DemoSeeder` lives with `DatabaseSeeder`, outside the modules.
3. **A demo actor.** POS and payroll services act for the signed-in user. A new Identity contract, `DemoActor`, lets a seeder act as a demo account through the session guard and an in-memory session. It throws unless it runs from the console in local, staging or testing. Every demo seeder refuses production as well.
4. **History.** The sales seeder sets a fixed clock back to each demo day, so the sales fall over the last month. It restores the real clock when it ends.
5. **Pictures are drawn, not photographed.** GD draws avatars and product tiles (`DemoPictures`). No real person or product is shown, and every name, ID and address is invented (synthetic data only).
6. **Runs once.** Each part checks for its own data and skips if it is already there, so the command can be repeated.

## Consequences

- **No voids or refunds.** They need a supervisor's password and MFA code at the till. The void and refund reports therefore start empty.
- **Audit dates.** Audit rows from seeding carry the real time, not the demo day, so the audit log shows a burst of entries on the day of seeding.
- **Deploys don't load it.** It runs only by hand: deploys run `DatabaseSeeder`, which does not include it.
