# ADR 010 — Responsive data tables (cards for records, scroll for dense grids)

- **Status:** Accepted (2026-11-30, Spec 04 grilling)

## Context

Wide tables must become cards or scroll within their container on small screens. Established design systems (IBM Carbon, Material, Shopify Polaris, Apple HIG) choose by kind of data.

## Decision

`app-data-table` supports two small-screen layouts, chosen per page:

- **`layout="cards"`** for record lists (employees, users, sales, audit log). Below 720px each row renders as a card: a title line, two or three key fields, a status tag, and the row action; activating the card opens the detail.
- **`layout="scroll"`** for dense numeric grids (payroll entries, reports). The table keeps its columns and scrolls horizontally inside a focusable, labelled region, with the first column and the totals row sticky.

From 720px up both render as a normal table that scrolls inside its container, with the actions column pinned (design system `.table--pinned-last`). Columns declare `card: 'title' | 'meta' | 'hidden'` and `align: 'start' | 'end'` (money is end-aligned with tabular figures).

## Consequences

- Each page states which layout fits its data; reviewers check that choice.
- The page itself never scrolls horizontally at 320px; only the scroll-layout table region does.
