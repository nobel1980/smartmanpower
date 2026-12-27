SHELL := /bin/sh
DC := docker compose
CORE := $(DC) exec laravel-app
AI := $(DC) exec fastapi
WEB := $(DC) exec next

.PHONY: help up down build logs migrate seed test check lint types \
        test-core test-ai test-web leakage rls-check api-client

help:
	@echo "Targets: up down build logs migrate seed test check lint types leakage rls-check api-client"

up:
	$(DC) up -d

down:
	$(DC) down

build:
	$(DC) build

logs:
	$(DC) logs -f --tail=100

# Migrations run with the owner role (app_migrator), never the runtime role.
migrate:
	$(CORE) php artisan migrate --database=pgsql_migrator --force

seed:
	$(CORE) php artisan db:seed --force

# ---------- Lint ----------
lint:
	$(CORE) ./vendor/bin/pint --test
	$(AI) uv run ruff check .
	$(AI) uv run ruff format --check .
	$(WEB) npm run lint

# ---------- Types / static analysis ----------
types:
	$(CORE) ./vendor/bin/phpstan analyse --memory-limit=1G
	$(AI) uv run mypy app
	$(WEB) npm run typecheck

# ---------- Tests ----------
test-core:
	$(CORE) ./vendor/bin/pest

test-ai:
	$(AI) uv run pytest

test-web:
	$(WEB) npm test

leakage:
	$(CORE) ./vendor/bin/pest --group=tenant-leakage

# Fails if any table with tenant_id lacks (FORCE) RLS
rls-check:
	$(DC) exec -T postgres psql -v ON_ERROR_STOP=1 -U $${POSTGRES_USER:-postgres} -d $${POSTGRES_DB:-smartmanpower} -f /dev/stdin < infra/postgres/checks/rls_coverage.sql

test: test-core test-ai test-web

check: lint types test leakage rls-check

# Regenerate OpenAPI (Scramble) and the TS client
api-client:
	$(CORE) php artisan scramble:export --path=/var/www/docs-api/core.openapi.json
	cd packages/api-client && npm run generate
