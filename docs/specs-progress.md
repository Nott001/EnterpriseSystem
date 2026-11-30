# Specs progress

Status of each spec in `project-prompt-specs/`. A spec starts only when the owner names it
(CLAUDE.md, rule zero). Each row links to the spec's branch and report.

| Spec | Title | Status | Branch | Report |
|---|---|---|---|---|
| 00–03 | Master prompt, architecture, database, API and security standards | Read always | — | — |
| 04 | Foundation and walking skeleton | Merged into `main` (PR #1, 2026-11-30) | `spec/04-foundation` (deleted) | [spec-04-foundation](reports/spec-04-foundation.md) |
| 05 | Identity and access | Merged into `main` (PR #1, 2026-11-30) | `spec/05-identity-access` (deleted) | [spec-05-identity-access](reports/spec-05-identity-access.md) |
| 06 | Admin shell, settings and audit viewer | Built; awaiting the owner's review (not pushed) | `spec/06-admin-shell-settings-audit` | [spec-06-admin-shell-settings-audit](reports/spec-06-admin-shell-settings-audit.md) |
| 07 | Employees | Not started | — | — |
| 08 | POS catalog and builder | Not started | — | — |
| 09 | POS selling | Not started | — | — |
| 10 | Payroll | Not started | — | — |
| 11 | Reports and dashboard | Not started | — | — |
| 12 | Privacy and compliance operations | Not started | — | — |
| 13 | AWS deployment | Not started | — | — |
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
- **Open items:** confirming that the intermittent Firefox crash during local axe scans is environmental, by running it on CI; a screen reader pass; the CSP `trusted-types` allow-list; keyset paging for the audit log. See "Known limitations" and "What later specs need" in the report.

