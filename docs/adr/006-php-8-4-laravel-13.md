# ADR 006 — PHP 8.4 and Laravel 13

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Deviates from:** `04-foundation.md` §2.1 ("php-fpm 8.3"); consistent with `00` §3 ("PHP 8.3+", "Laravel 12.x or the newest supported major")

## Context

Laravel 13 (released March 2026) is the newest supported major and requires PHP 8.3 or later. Laravel 14 has not shipped. PHP 8.3 receives security fixes until the end of 2027, PHP 8.4 until the end of 2028. The development machine runs PHP 8.4.

## Decision

Use **Laravel 13** on **PHP 8.4** (php-fpm 8.4 image locally and in CI; the same version on EC2 in Spec 13). `declare(strict_types=1)` everywhere, as the standard requires.

## Consequences

- One extra year of security support compared with 8.3.
- Libraries must support PHP 8.4; all tools named in the specs do.
