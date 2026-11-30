# ADR 023 — Login and My Account pages: deviations from the design system

- **Status:** Accepted (2026-11-30, Spec 05 grilling)

## Context

The design system's `/login` and `/account` pages (sections 12 and 16) predate the security specs. Specs win on technical matters; the design system wins on visuals.

## Decision

Layout, colours and components follow the design system, with these changes:

1. No "Cashier PIN" tab. No spec defines a PIN; a later POS spec may add one.
2. No "Remember me" (Spec 05 §6).
3. No "attempts left before lockout" message: it would reveal that the username exists (AUTH-03).
4. The field is "Username", not "Employee ID or username" (Spec 05 §3).
5. The pre-login brand panel shows no business figures (sales, staff on shift).
6. The My Account password hint follows AUTH-02: 12 to 128 characters, any characters, no composition rules.

## Consequences

- The design-system pages remain the visual reference; these six points are the only content differences.
