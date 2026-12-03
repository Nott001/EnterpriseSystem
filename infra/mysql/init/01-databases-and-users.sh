#!/usr/bin/env bash
# Runs once, when the MySQL data directory is first created (docker-entrypoint-initdb.d).
# Creates the dev and test schemas and the least-privilege users (01b §7, ADR 014).
# app_rw / app_readonly table privileges come from infra/db/grants.sql (applied by `make grants`).
set -euo pipefail

: "${DB_MIGRATOR_PASSWORD:?}" "${DB_PASSWORD:?}" "${DB_READONLY_PASSWORD:?}" "${DB_RETENTION_PASSWORD:?}"

mysql --protocol=socket -uroot -p"${MYSQL_ROOT_PASSWORD}" <<SQL
CREATE DATABASE IF NOT EXISTS erp_dev  CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;
CREATE DATABASE IF NOT EXISTS erp_test CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci;

CREATE USER IF NOT EXISTS 'app_migrator'@'%' IDENTIFIED BY '${DB_MIGRATOR_PASSWORD}' REQUIRE SSL;
CREATE USER IF NOT EXISTS 'app_rw'@'%'       IDENTIFIED BY '${DB_PASSWORD}'          REQUIRE SSL;
CREATE USER IF NOT EXISTS 'app_readonly'@'%' IDENTIFIED BY '${DB_READONLY_PASSWORD}' REQUIRE SSL;
-- The retention/archive command only (01b §7, spec 12); it may delete aud_logs after archiving.
CREATE USER IF NOT EXISTS 'app_retention'@'%' IDENTIFIED BY '${DB_RETENTION_PASSWORD}' REQUIRE SSL;

-- app_migrator: DDL + DML on the app schemas; no GRANT OPTION, no SUPER.
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, LOCK TABLES ON erp_dev.*  TO 'app_migrator'@'%';
GRANT SELECT, INSERT, UPDATE, DELETE, CREATE, ALTER, DROP, INDEX, REFERENCES,
      CREATE VIEW, SHOW VIEW, LOCK TABLES ON erp_test.* TO 'app_migrator'@'%';
-- Parallel test runs use erp_test_<suffix> schemas, and the schema-lint rule tests create and drop
-- <test schema>_lint scratch schemas. The wildcard covers all of them (never erp_dev or production).
-- The heredoc is unquoted (it expands the passwords), so the backticks and the backslash are escaped.
GRANT ALL PRIVILEGES ON \`erp\\_test%\`.* TO 'app_migrator'@'%';
FLUSH PRIVILEGES;
SQL
