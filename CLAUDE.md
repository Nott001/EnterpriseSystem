# CLAUDE.md — OmniProduct (POS, HR, Payroll)

Single-tenant web app on AWS. Claude acts as tech lead: plan, delegate to subagents, review, merge.

## Rule zero: the user starts every spec

- Never start a spec on your own. A spec begins only when the user's message names it ("Build Spec 05").
- Finishing a spec, or the user saying "looks good", is **not** a start signal.
- Don't read ahead into, or touch, any later spec.
- Each spec runs: grill (record answers as ADRs) → plan (wait for approval) → build test-first → verify → report → stop.

## Sources of truth

- `project-prompt-specs/` — start with `00-MASTER-PROMPT.md`; always read 00, 01, 01b, 02, 03 plus the current spec and the "Provides" sections of the specs it depends on.
- `design-system/pos-design-system.html` — visuals.
- Specs win on technical matters; the design system wins on visuals; `01b` wins over any spec's Data section.
- Unclear or conflicting? Ask the user. Don't assume.
- Decisions made with the user live in `docs/adr/`.

## Non-negotiables

- Stack and conventions per `00` §3–4 (money in integer centavos, rates in ppm, ULIDs, UTC). A new dependency or deviation needs an ADR **and** the user's OK.
- Responsive from 320px to large desktop, mobile-first, design-system tokens; touch, mouse and keyboard; 44px touch targets; WCAG 2.2 AA; POS optimised for tablets; wide tables become cards or scroll in their container. Test phone, tablet and desktop sizes in every UI spec.
- All CI gates stay green. Never skip or weaken tests.
- No secrets in the repo. Synthetic data only.
- One branch per spec. Push, open PRs or merge only with the user's approval.
- Ask before AWS changes, anything paid, or destructive commands.

## Working style

- Subagents: 2–4 at a time, current spec only, each in its own git worktree with clearly owned files. Claude keeps migrations, shared code and config. Run tests and review the diff before merging.
- After each spec: `security-review`; plus `database-review` if it has migrations and `accessibility-review` if it has UI.
- Chat updates are terse (caveman); questions, plans, reports and files use full sentences.
- Finish each spec by updating `docs/specs-progress.md` and `docs/CHANGELOG.md`.

## Obsidian notes

`/home/nott/OBSIDIAN/general/Claude-Notes/Enterprise-System/` — Home (map and status), plus notes per spec, decision, module and session, and a glossary. Frontmatter and `[[links]]`; summarise and link to repo files, don't copy. No secrets or personal data. The repo wins if they disagree. Read Home and the latest session note at session start; write a session note at session end.
