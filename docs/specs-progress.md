# Specs progress

Status of each spec in `project-prompt-specs/`. A spec starts only when the owner names it
(CLAUDE.md, rule zero). Each row links to the spec's branch and report.

| Spec | Title | Status | Branch | Report |
|---|---|---|---|---|
| 00–03 | Master prompt, architecture, database, API and security standards | Read always | — | — |
| 04 | Foundation and walking skeleton | Merged into `main` (PR #1, 2026-11-30) | `spec/04-foundation` (deleted) | [spec-04-foundation](reports/spec-04-foundation.md) |
| 05 | Identity and access | Merged into `main` (PR #1, 2026-11-30) | `spec/05-identity-access` (deleted) | [spec-05-identity-access](reports/spec-05-identity-access.md) |
| 06 | Admin shell, settings and audit viewer | Merged into `main` (PR #7, 2026-12-01) | `spec/06-admin-shell-settings-audit` | [spec-06-admin-shell-settings-audit](reports/spec-06-admin-shell-settings-audit.md) |
| 07 | Employees | Merged into `main` (PR #8, 2026-12-01) | `spec/07-employees` | [spec-07-employees](reports/spec-07-employees.md) |
| 08 | POS catalog and builder | Merged into `main` (PR #9, 2026-12-02) | `spec/08-catalog-builder` | [spec-08-pos-catalog-builder](reports/spec-08-pos-catalog-builder.md) |
| 09 | POS selling | Merged into `main` (PR #11, 2026-12-02) | `spec/09-pos-selling` | [spec-09-pos-selling](reports/spec-09-pos-selling.md) |
| 10 | Payroll | Merged into `main` (2026-12-03) | `spec/10-payroll` | [spec-10-payroll](reports/spec-10-payroll.md) |
| 11 | Reports and dashboard | Merged into `main` (PR #14, 2026-12-03) | `spec/11-reports-dashboard` | [spec-11-reports-dashboard](reports/spec-11-reports-dashboard.md) |
| 12 | Privacy and compliance operations | Merged into `main` (PR #16, 2026-12-03) | `spec/12-privacy-compliance-ops` | [spec-12-privacy-compliance-ops](reports/spec-12-privacy-compliance-ops.md) |
| 13 | AWS deployment | Built and validated offline, not applied; waiting for the owner | `spec/13-aws-deployment` | [spec-13-aws-deployment](reports/spec-13-aws-deployment.md) |
| 14 | Performance, security testing and go-live | Not started | — | — |

## Spec 04 — Foundation and walking skeleton

- **Decisions:** ADRs 001–016 in `docs/adr/`.
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-04-foundation.md`.
- **Acceptance criteria:** all 12 met; evidence is in the report.
- **Open items handed to later specs:** see "Known limitations" and "What Spec 05 needs" in the report.

## Spec 05 — Identity and access

- **Decisions:** ADRs 017–025 in `docs/adr/` (ADR 020 amended by the security review).
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-05-identity-access.md`.
- **Acceptance criteria:** all 11 met; evidence is in the report.
- **Open items:** Argon2id tuning on AWS, and the handovers listed under "Known limitations" and "What Spec 06 needs" in the report.

## Spec 06 — Admin shell, settings and audit viewer

- **Decisions:** ADR 026 (items 1–24) and ADR 027 in `docs/adr/`.
- **Plan:** `docs/superpowers/plans/2026-11-30-spec-06-admin-shell-settings-audit.md`.
- **Acceptance criteria:** all 8 met; evidence is in the report.
- **Open items:** a screen reader pass; the CSP `trusted-types` allow-list; keyset paging for the audit log. See "Known limitations" and "What later specs need" in the report.

## Spec 07 — Employees

- **Decisions:** ADR 028 (items 1–15 from the grilling, 16–21 recorded during the build) in `docs/adr/`.
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-07-employees.md`.
- **Acceptance criteria:** all 9 met; evidence is in the report.
- **Open items:** the owner's decision on who may link a user account to an employee (security finding 1); a screen reader pass; showing and changing the link on the user detail page. See "Known limitations" and "What later specs need" in the report.

## Spec 08 — POS catalog and builder

- **Decisions:** ADR 029 (items 1–20 from the grilling; 21–40 recorded during the build, accepted by the owner on 2026-12-02).
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-08-pos-catalog-builder.md`.
- **Acceptance criteria:** all 9 met; criterion 7's cashier grid is built in Spec 09 with the same component. Evidence is in the report.
- **Open items:** a screen reader pass. See "Known limitations" and "What later specs need" in the report.

## Spec 09 — POS selling

- **Decisions:** ADR 030. Items 1–17 come from the grilling and were accepted by the owner. Build decisions 1–16 were accepted by the owner on 2026-12-02.
- **Plan:** `docs/superpowers/plans/2026-12-02-spec-09-pos-selling.md`.
- **Acceptance criteria:** all 12 met; evidence is in the report. `POST /pos/sales` p95 is 23.9 ms locally.
- **Open items:**
  - A screen-reader pass.
  - Retention for `pos_authorizations` (Spec 13).
  - See "Known limitations" and "What later specs need" in the report.

## Spec 10 — Payroll

- **Decisions:** ADR 034, items 1–16 from the grilling, all accepted by the owner. Item 2 closes Spec 07's open item on the account link.
- **Plan:** `docs/superpowers/plans/2026-12-02-spec-10-payroll.md`.
- **Acceptance criteria:** all 10 met; evidence is in the report.
- **Open items:**
  - A screen-reader pass.
  - Retention for pay records (Specs 12 and 13).
  - See "Known limitations" and "What later specs need" in the report.

## Spec 11 — Reports and dashboard

- **Decisions:** ADR 035, items from the grilling, all accepted by the owner, plus the amendment "Task 12, item 20 as built".
- **Plan:** `docs/superpowers/plans/2026-12-03-spec-11-reports-dashboard.md`.
- **Acceptance criteria:** all 9 met; evidence is in the report (`docs/reports/spec-11-reports-dashboard.md`).
- **Open items:**
  - A screen-reader pass.
  - Retention for `rpt_payroll_entries` alongside the pay records (Spec 12).
  - See "Known limitations" and "What later specs need" in the report.

## Spec 13 — AWS deployment

- **Decisions:** ADR 032 (items 1–17 accepted, 18–24 for review) and ADR 033 in `docs/adr/`.
- **Plan:** `docs/superpowers/plans/2026-12-01-spec-13-aws-deployment.md`.
- **Acceptance criteria:** built and tested offline; every criterion that needs the live account is **not verified**. See the report.
- **Open items:** the owner's first apply, the live checks, the restore drill, the first CI run of the new jobs.

## OmniProduct polish (not a spec; owner request, 2026-12-04)

- **Decisions:** ADR 040.
- **Branch:** `feat/omniproduct-polish`.
- **Scope:** rename to OmniProduct with the logo; "remember this device" for MFA; POS terminals limited to accounts
  linked to an employee; dashboard sales charts; a clearer header; admin "view as"; the standard privacy notice;
  an image upload at product creation.
- **Open items:** confirm the DPO email in the notice; link real POS accounts on the preview to employees; a
  screen-reader pass of the new banner and charts.

## Fewer roles (not a spec; owner request, 2026-12-04)

- **Decisions:** ADR 042.
- **Branch:** `feat/role-consolidation`.
- **Scope:** six roles. Accounting replaces Payroll Officer and Payroll Approver. Administrator takes over IT Admin,
  Auditor and DPO, and authorizes at terminals. Store Supervisor is removed. A migration moves existing accounts.
- **Open items:** after the deploy, a Super Admin makes the former supervisors who should still authorize voids and
  refunds administrators (the migration made them cashiers). Payroll needs two Accounting users, or a Super Admin as
  the second person.
