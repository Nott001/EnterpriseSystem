# ADR 047 — Accounting reads sales reports

- **Status:** Accepted (2026-12-07). The owner asked for it directly ("accounting should see sales reports too").
- **Amends:** ADR 042 (role consolidation), the permission matrix in `IdentitySeeder`.

## Decision

- The Accounting role gets `reports.sales` and `reports.sales_all`.
- Without `reports.sales_all`, sales reports are limited to the terminals a user is assigned to. Accounting is assigned
  to no terminals, so it needs both permissions to see any figures.
- Deploys pick up the grant through `db:seed`, which adds grants and never removes them. No migration is needed.

## Consequences

- Accounting sees sales figures, the sales dashboard widgets and sales exports for every terminal. These are business
  data, not personal data beyond what the sales reports already show to Admin.
