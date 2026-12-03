# ERP-lite developer commands. Everything runs in Docker (ADR 013, ADR 014).
SHELL := /bin/bash
.DEFAULT_GOAL := help

DC      := docker compose
PHP     := $(DC) exec -T php
ARTISAN := $(PHP) php artisan
NODE    := $(DC) run --rm node
PW      := $(DC) --profile tools run --rm -T playwright

# Tool images pinned by digest (refresh through Dependabot / docs/runbooks/repo-settings.md).
SPECTRAL := stoplight/spectral:6.17.1@sha256:3b05e6cd9d43375c454cc0c022e91b3285851043b05c3e738342ea3f84cde76d
SEMGREP  := semgrep/semgrep:1.186.0@sha256:6e1b04340e60e910fbb4ddbf3c857ab0918f064417ad5ac530014ccb3cf8c8f1
GITLEAKS := zricethezav/gitleaks:v8.30.1@sha256:c00b6bd0aeb3071cbcb79009cb16a60dd9e0a7c60e2be9ab65d25e6bc8abbb7f

.PHONY: help setup certs install up down fresh grants test lint analyse fixtures dev build e2e bench admin hooks ci ci-php ci-js ci-e2e ci-security ci-openapi ci-migrations arch-canary

help: ## List targets
	@grep -E '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  %-14s %s\n",$$1,$$2}'

setup: certs ## First-time setup: TLS certs and a .env with generated secrets
	@if [[ ! -f .env ]]; then \
	  cp .env.example .env; \
	  for k in DB_PASSWORD DB_MIGRATOR_PASSWORD DB_READONLY_PASSWORD DB_RETENTION_PASSWORD MYSQL_ROOT_PASSWORD AWS_SECRET_ACCESS_KEY BLIND_INDEX_KEY; do \
	    sed -i "s|^$$k=.*|$$k=$$(openssl rand -hex 24)|" .env; \
	  done; \
	  sed -i "s|^APP_KEY=.*|APP_KEY=base64:$$(openssl rand -base64 32)|" .env; \
	  sed -i "s|^HOST_UID=.*|HOST_UID=$$(id -u)|; s|^HOST_GID=.*|HOST_GID=$$(id -g)|" .env; \
	  echo "created .env with generated secrets"; \
	else echo ".env exists; left unchanged"; fi
	@[[ -f backend/.env ]] || echo "# Intentionally empty: configuration comes from the container environment (root .env)." > backend/.env

certs: ## Generate local dev CA, nginx and MySQL certificates
	@infra/scripts/make-certs.sh

install: ## Install PHP and JS dependencies (in the containers, from the lock files)
	$(PHP) composer install --no-interaction --no-progress --prefer-dist
	$(NODE) npm ci --no-audit --no-fund

up: ## Start the stack (https://localhost)
	@[[ -f frontend/dist/index.html ]] || { mkdir -p frontend/dist && cp frontend/dist-placeholder/index.html frontend/dist/; }
	$(DC) up -d --build --wait nginx php mysql mailpit minio
	@# Spec 11 (ADR 035 item 12): the queue worker builds projections and exports; the scheduler runs the nightly jobs.
	$(DC) up -d --build queue scheduler

down: ## Stop the stack
	$(DC) down

fresh: ## Rebuild erp_dev: migrate (as app_migrator), apply grants, seed, ensure the MinIO bucket
	$(ARTISAN) migrate:fresh --database=migrator --force
	$(ARTISAN) db:grants --database=erp_dev
	$(ARTISAN) db:seed --database=migrator --force
	$(ARTISAN) storage:ensure-bucket

grants: ## Apply infra/db/grants.sql to erp_dev and erp_test
	$(ARTISAN) db:grants --database=erp_dev
	$(ARTISAN) db:grants --database=erp_test

test: ## Backend and frontend unit/feature tests (tests migrate erp_test and apply grants themselves)
	$(PHP) ./vendor/bin/pest
	@if [[ -f frontend/package.json ]]; then $(NODE) npm test; fi

lint: ## Code style and lint checks
	$(PHP) ./vendor/bin/pint --test
	@if [[ -f frontend/package.json ]]; then $(NODE) sh -c "npm run lint && npm run format:check"; fi

analyse: ## Static analysis and architecture boundaries
	$(PHP) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
	$(PHP) ./vendor/bin/deptrac analyse --no-progress
	@if [[ -f frontend/package.json ]]; then $(NODE) npm run typecheck; fi

fixtures: ## Run the shared calculation fixtures in PHP and JS (same shared/fixtures files)
	$(PHP) ./vendor/bin/pest modules/Shared/Tests/Unit/FixturesTest.php
	$(NODE) npx vitest run tests/fixtures.test.js

dev: ## Rebuild the SPA on every change (served by nginx)
	$(NODE) npm run build:watch

build: ## Production build of the SPA
	$(NODE) sh -c "npm ci && npm run build && npm run size"

e2e: ## Reset erp_dev, create e2e.root, build the SPA with the gallery, run the Playwright matrix against https://nginx
	@# ADR: e2e resets erp_dev (synthetic data only) so the scenario can create its Super Admin every run.
	$(MAKE) fresh
	@# The worker may have started before composer install or the fresh database; start it clean.
	$(DC) restart queue scheduler
	@mkdir -p frontend/e2e/.auth && rm -f frontend/e2e/.auth/*.json
	@$(ARTISAN) iam:create-super-admin --username=e2e.root --email=root@example.test --display-name='E2E Root' \
	  | sed -n 's/^One-time password: //p' | tr -d '\r' \
	  | { read -r pw && [ -n "$$pw" ] && printf '{"username":"e2e.root","password":"%s"}\n' "$$pw" > frontend/e2e/.auth/root.json; } \
	  || { echo "could not create e2e.root"; exit 1; }
	$(NODE) sh -c "VITE_ENABLE_GALLERY=true npm run build"
	$(PW) npx playwright test

bench: ## Benchmarks (ADR 030 item 15): 100 sequential POST /pos/sales, p95 under 400 ms
	$(PHP) ./vendor/bin/pest --group=benchmark
	@cat backend/storage/logs/pos-sale-benchmark.json

admin: ## Create a Super Admin interactively (prints a one-time password once)
	$(DC) exec php php artisan iam:create-super-admin

hooks: ## Install git hooks (Gitleaks pre-commit)
	git config core.hooksPath .githooks

ci: ci-php ci-js ci-openapi ci-migrations ci-security ci-e2e ## Every CI job, locally in Docker
	@echo "make ci: all jobs passed"

ci-php: ## Pint, PHPStan, Deptrac, Pest with coverage >= 80% on Domain/Application
	$(PHP) ./vendor/bin/pint --test
	$(PHP) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
	$(PHP) ./vendor/bin/deptrac analyse --no-progress
	$(PHP) ./vendor/bin/pest --coverage --min=80

ci-js: ## ESLint, Prettier, tsc, Vitest, production build and size budget
	$(NODE) sh -c "npm run lint && npm run format:check && npm run typecheck && npm test && npm run build && npm run size"

ci-e2e: e2e ## Playwright matrix (ADR 011), then a production build without the gallery
	$(NODE) npm run build
	@! grep -rq "_gallery" frontend/dist || { echo "gallery leaked into the production build"; exit 1; }

ci-openapi: ## Spectral lint and route/OpenAPI drift check
	docker run --rm -v "$(CURDIR):/work:ro" -w /work $(SPECTRAL) lint docs/openapi.yaml --ruleset .spectral.yaml --fail-severity error
	$(ARTISAN) api:drift

ci-migrations: ## migrate:fresh, rollback, migrate on erp_test as app_migrator
	$(PHP) env DB_DATABASE=erp_test php artisan migrate:fresh --database=migrator --force
	$(PHP) env DB_DATABASE=erp_test php artisan migrate:rollback --database=migrator --force
	$(PHP) env DB_DATABASE=erp_test php artisan migrate --database=migrator --force

ci-security: ## Semgrep, Gitleaks (full history), composer audit, npm audit
	docker run --rm -v "$(CURDIR):/src:ro" -w /src $(SEMGREP) semgrep scan --metrics=off --error --config p/owasp-top-ten --config p/php --config p/javascript
	docker run --rm -v "$(CURDIR):/repo:ro" -w /repo $(GITLEAKS) git --redact --config .gitleaks.toml /repo
	$(PHP) composer audit --no-interaction
	$(NODE) npm audit --omit=dev --audit-level=high

arch-canary: ## Prove the architecture checks fail on a forbidden import
	@bash infra/scripts/arch-canary.sh
