# ADR 005 — MySQL 8.4 LTS instead of 8.0

- **Status:** Accepted (2026-11-30, Spec 04 grilling)
- **Deviates from:** `00-MASTER-PROMPT.md` §3, `01b-database-standard.md` §1 ("MySQL 8.0")

## Context

The specs choose MySQL 8.0 on Amazon RDS. RDS standard support for MySQL 8.0 ended on 31 July 2026. Instances still on 8.0 are enrolled automatically in RDS Extended Support, which is billed per vCPU-hour. MySQL 8.4 is the current LTS line, with RDS standard support until 31 July 2029.

## Decision

Use **MySQL 8.4 LTS** everywhere: local Docker, CI and RDS (Spec 13). Every 01b rule still applies unchanged: InnoDB, `utf8mb4_0900_ai_ci`, `ascii_bin` codes, CHECK constraints, generated columns, `sql_mode`, UTC, `require_secure_transport=ON`.

## Consequences

- No Extended Support charges; longer support window.
- The default authentication plugin is `caching_sha2_password` (`mysql_native_password` is disabled by default). Laravel's PDO driver supports it over TLS.
- 01b §1 and 00 §3 should read "MySQL 8.4"; this ADR is the authority until those files are edited.
