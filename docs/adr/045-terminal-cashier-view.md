# ADR 045 — Cashier view from the terminals list

- **Status:** Superseded by ADR 046 (2026-12-06). This decision shipped in v0.4.0; the owner replaced the literal
  cashier view with a read-only terminal preview.
- **Builds on:** ADR 040 item 6 ("view as"), ADR 041 item 3 (the user page entry point) and ADR 030 item 5 (the
  session's terminal binding).

## Context

An administrator who supports a till had to find the terminal's assigned cashier in the employee or user list and
start "view as" there, then navigate to the register and choose the terminal. The terminals list already shows the
accounts assigned to each terminal, so the shortest path is from that row.

## Decision

1. **A "Cashier view" row action.** It shows only with `users.view_as`, on an active terminal with at least one
   assigned account. The action opens a small dialog listing those accounts; the administrator picks the cashier
   whose point of view to open.
2. **It reuses "view as" unchanged.** The server still refuses the administrator's own account, disabled accounts
   and privileged accounts, and the view stays read-only with personal data masked. Starting it is audited as
   `user.view_as_started` under the administrator's name, and the existing bottom bar returns to the admin.
3. **It opens the register bound to that terminal.** `startViewAs` gains an optional destination. The terminals page
   passes `/pos?terminal=<ulid>`; the register consumes that query once and calls `POST /pos/context/terminal`
   before its first context read, so the correct terminal is selected even when the cashier may use several.
4. **No new endpoint or permission.** The chooser uses the accounts already returned with the terminal. Assignment,
   the published layout and the shift state all come from the existing POS context.

## Consequences

- The administrator sees exactly the cashier's screen, including its current shift state. If the cashier has no open
  shift, that is the shift-opening screen; the read-only guard refuses opening one until the administrator returns.
- A terminal with no assigned accounts has no "Cashier view" action. Choosing an administrator (who may be assigned
  to authorize at the till) is refused by the existing server rule and shown in the dialog.
- The register accepts `?terminal=` as a general deep link; it is consumed once and later context refreshes use
  `GET /pos/context`.
