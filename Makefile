# ERP-lite developer commands. Everything runs in Docker (ADR 013, ADR 014).
SHELL := /bin/bash
.DEFAULT_GOAL := help

DC      := docker compose
PHP     := $(DC) exec -T php
ARTISAN := $(PHP) php artisan
NODE    := $(DC) run --rm node

.PHONY: help setup certs up down fresh grants test lint analyse fixtures dev build e2e hooks ci

help: ## List targets
	@grep -E '^[a-z-]+:.*?## ' $(MAKEFILE_LIST) | awk 'BEGIN{FS=":.*?## "}{printf "  %-10s %s\n",$$1,$$2}'

setup: certs ## First-time setup: TLS certs and a .env with generated secrets
	@if [[ ! -f .env ]]; then \
	  cp .env.example .env; \
	  for k in DB_PASSWORD DB_MIGRATOR_PASSWORD DB_READONLY_PASSWORD MYSQL_ROOT_PASSWORD AWS_SECRET_ACCESS_KEY; do \
	    sed -i "s|^$$k=.*|$$k=$$(openssl rand -hex 24)|" .env; \
	  done; \
	  sed -i "s|^APP_KEY=.*|APP_KEY=base64:$$(openssl rand -base64 32)|" .env; \
	  sed -i "s|^HOST_UID=.*|HOST_UID=$$(id -u)|; s|^HOST_GID=.*|HOST_GID=$$(id -g)|" .env; \
	  echo "created .env with generated secrets"; \
	else echo ".env exists; left unchanged"; fi
	@[[ -f backend/.env ]] || echo "# Intentionally empty: configuration comes from the container environment (root .env)." > backend/.env

certs: ## Generate local dev CA, nginx and MySQL certificates
	@infra/scripts/make-certs.sh

up: ## Start the stack (https://localhost)
	@[[ -f frontend/dist/index.html ]] || { mkdir -p frontend/dist && cp frontend/dist-placeholder/index.html frontend/dist/; }
	$(DC) up -d --build nginx php mysql mailpit minio

down: ## Stop the stack
	$(DC) down

fresh: ## Rebuild erp_dev: migrate (as app_migrator), apply grants, seed
	$(ARTISAN) migrate:fresh --database=migrator --force
	$(ARTISAN) db:grants --database=erp_dev
	$(ARTISAN) db:seed --force

grants: ## Apply infra/db/grants.sql to erp_dev and erp_test
	$(ARTISAN) db:grants --database=erp_dev
	$(ARTISAN) db:grants --database=erp_test

test: ## Backend and frontend unit/feature tests
	$(PHP) env DB_DATABASE=erp_test php artisan migrate:fresh --database=migrator --force
	$(PHP) env DB_DATABASE=erp_test php artisan db:grants --database=erp_test
	$(PHP) ./vendor/bin/pest
	@if [[ -f frontend/package.json ]]; then $(NODE) npm test; fi

lint: ## Code style and lint checks
	$(PHP) ./vendor/bin/pint --test
	@if [[ -f frontend/package.json ]]; then $(NODE) sh -c "npm run lint && npm run format:check"; fi

analyse: ## Static analysis and architecture boundaries
	$(PHP) ./vendor/bin/phpstan analyse --memory-limit=1G --no-progress
	$(PHP) ./vendor/bin/deptrac analyse --no-progress
	@if [[ -f frontend/package.json ]]; then $(NODE) npm run typecheck; fi

fixtures: ## Run the shared calculation fixtures in PHP and JS
	$(PHP) ./vendor/bin/pest --filter=Fixtures
	$(NODE) npx vitest run tests/fixtures.test.js

dev: ## Rebuild the SPA on every change (served by nginx)
	$(NODE) npm run build:watch

build: ## Production build of the SPA
	$(NODE) sh -c "npm ci && npm run build && npm run size"

hooks: ## Install git hooks (Gitleaks pre-commit)
	git config core.hooksPath .githooks
