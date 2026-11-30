# Specs progress

Status of each spec in `project-prompt-specs/`. A spec starts only when the owner names it
(CLAUDE.md, rule zero). Each row links to the spec's branch and report.

| Spec | Title | Status | Branch | Report |
|---|---|---|---|---|
| 00–03 | Master prompt, architecture, database, API and security standards | Read always | — | — |
| 04 | Foundation and walking skeleton | Built and verified locally; waiting for the owner's review | `spec/04-foundation` | [spec-04-foundation](reports/spec-04-foundation.md) |
| 05 | Identity and access | Built and verified locally; waiting for the owner's review | `spec/05-identity-access` | [spec-05-identity-access](reports/spec-05-identity-access.md) |
| 06 | Admin shell, settings and audit viewer | Not started | — | — |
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
- **Open items:** two low security findings (mail the old address on an email change; a per-account limit on reset mails), Argon2id tuning on AWS, and the handovers listed under "Known limitations" and "What Spec 06 needs" in the report.
