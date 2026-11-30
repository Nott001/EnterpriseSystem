# ADR 001 — Modular monolith with enforced module boundaries

- **Status:** Accepted (2026-11-30, recorded during Spec 04 from `01-architecture.md` §1–3)

## Context

ERP-lite covers identity, audit, settings, employees, a POS catalog and register, payroll, reporting and privacy operations for one company. One developer builds and runs it on a small AWS footprint (spec 13). Separate services would multiply deployment, networking, observability and data-consistency work without a matching benefit at this scale, but an unstructured monolith would let payroll, sales and HR logic tangle together.

## Decision

Build **one deployable Laravel application split into ten modules** under `backend/modules/<Module>` (Shared, Identity, Audit, Settings, Employees, Catalog, Sales, Payroll, Reporting, Privacy).

- Each module owns its domain logic, its tables (by prefix: `iam_`, `aud_`, `sys_`, `hr_`, `cat_`, `pos_`, `pay_`, `rpt_`, `prv_`) and its HTTP routes.
- Inside a module: `Domain` (pure PHP, no `Illuminate\*`), `Application`, `Infrastructure`, `Http`, `Contracts`, `Database`, `Tests`.
- Modules talk to each other only through another module's `Contracts` namespace (interfaces, DTOs, events) and domain events. No cross-module joins or Eloquent models.
- The dependency rules in `01` §2 are enforced by **Deptrac** (`backend/deptrac.yaml`) and Pest architecture tests (`tests/Architecture/DomainPurityTest.php`); `make arch-canary` proves both fail on a forbidden import.

## Consequences

- One build, one deploy, one database, simple transactions inside a request.
- Boundaries are mechanical, not a convention: CI fails on a violation.
- A module could later be extracted behind its contracts without rewriting callers.
- Some indirection (contracts, null implementations until the owning spec lands, e.g. `PermissionChecker` until spec 05) is the price of the boundaries.
