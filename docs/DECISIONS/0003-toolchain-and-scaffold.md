# 0003. Toolchain and Milestone 0 scaffold

- **Status:** Accepted
- **Date:** 2026-12-25

## Context
Milestone 0 needs the three apps to exist so `make up` and CI can run. The developer
machine is Windows with WAMP PHP 8.2 (no `pdo_pgsql`) and no `make`, while the
playbook targets PHP 8.3+.

## Decision
- **apps/core:** Laravel 12 on PHP 8.3 (`composer.json` requires `^8.3`, `config.platform.php=8.3`).
  All PHP tooling (composer, artisan, Pint, Larastan, Pest) runs inside the
  `infra/docker/core` image, not on the host PHP.
  - Infra packages only: Sanctum (`install:api`), Horizon, Reverb, Scramble.
  - Dev: Pest 4 (replaces the PHPUnit runner), Larastan level 8 (`phpstan.neon`), Pint.
  - Two DB connections: `pgsql` → `app_runtime` (runtime), `pgsql_migrator` → `app_migrator` (migrations only).
  - API-only: the Vite/Blade frontend was removed; the UI is apps/web.
  - Empty `app/Domain/{Platform,Recruitment,Processing,Finance,Communication}`.
- **apps/ai:** FastAPI on Python 3.12 managed by uv (`python-preference = only-managed`
  locally; the Docker image overrides it with `UV_PYTHON_PREFERENCE=only-system`).
  Ruff, mypy `--strict`, pytest. Only `/health`, `/ready` and an ARQ no-op job.
- **apps/web:** Next.js 15 (App Router, TS strict, Tailwind 4, ESLint) with next-intl
  (`bn`, `en`, cookie-based locale, default `en`), Noto Sans Bengali, Vitest.
  A test checks that `bn` and `en` define the same message keys.
- **make:** the Makefile stays the single entry point; Windows developers install
  `make` (Git Bash, Chocolatey or WSL).
- **Infra adjustments:**
  - `cgr.dev/chainguard/minio:latest` replaces `minio/minio` (removed from Docker Hub).
  - `HTTP_PORT` defaults to `8088` so nginx does not conflict with WAMP/Apache on port 80;
    `NEXT_PUBLIC_API_URL` matches `http://localhost:8088/api`.
  - Extensions (`vector`, `pgcrypto`, `citext`, `pg_trgm`) live in a dedicated `extensions`
    schema and `PUBLIC` has no privileges on `public`, strictly confining `ai_runtime` to
    `ai` + `extensions`.

## Consequences
- Host PHP version doesn't matter; CI and containers match.
- Feature tests currently run on in-memory SQLite (`phpunit.xml`). Milestone 1.1
  must switch them to PostgreSQL so the RLS and tenant-leakage tests run against real policies.
- On Windows PowerShell, call `npm.cmd` / `npx.cmd` (script execution policy blocks `npm.ps1`).
