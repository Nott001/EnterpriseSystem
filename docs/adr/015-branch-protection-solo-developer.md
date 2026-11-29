# ADR 015 — Branch protection for a single developer

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Deviates from:** SDLC-01 ("PR + 1 review + green CI required to merge to `main`")

## Context

Pull requests are opened from the owner's GitHub account by the coding agent. GitHub does not let an author approve their own pull request, so a required approving review would block every merge.

## Decision

`main` protection: pull request required, all CI checks required and up to date, **0 required approvals**, no direct pushes, no force pushes, linear history, signed release tags.

**Compensating controls:** every merge needs the owner's explicit approval in the working session; the agent's review notes (security, database and accessibility reviews) are posted in the pull request; CI gates cannot be skipped or weakened.

## Consequences

- SOC 2 CC8.1 / ISO A.8.32 evidence relies on the PR record plus the recorded approval. A second reviewer account can restore the 1-approval rule later without other changes.
