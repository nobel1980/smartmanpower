# ProbashiAI / SmartManpower

Multi-tenant, AI-native overseas recruitment and travel ERP.

**Stack:** Laravel 12 (core ERP) · FastAPI (AI) · Next.js 15 (web) · PostgreSQL 16 + pgvector · Redis · PWA first, Flutter later.

## Architecture & security highlights

- **Strict service boundaries:** Next.js talks only to Laravel (`@smartmanpower/api-client`). FastAPI is internal-only and never writes business tables.
- **PostgreSQL `FORCE RLS` multi-tenancy:** Shared schema with `tenant_id UUID NOT NULL` and `FORCE ROW LEVEL SECURITY` on every tenant table. Three DB roles isolate privileges: `app_migrator` (owner), `app_runtime` (`NOBYPASSRLS`), and `ai_runtime` (confined to `ai` + `extensions` schemas).
- **Tamper-evident audit trail:** `audit_logs` is append-only at 3 layers (Eloquent guard, `REVOKE UPDATE/DELETE` from `app_runtime`, and `app.forbid_mutation()` trigger) with automatic credential/PII redaction and `X-Request-Id` correlation.
- **Feature entitlements:** `Feature::enabled(...)` / `feature:<key>` middleware resolves inactive-tenant fail-closed → per-tenant override → global kill-switch → active plan entitlement.
- **Typed API contract:** Laravel exports `docs/API/core.openapi.json` via Scramble; `packages/api-client/src/schema.d.ts` is generated via `openapi-typescript` with Sanctum CSRF cookie middleware.
- **Bilingual UI (`bn` / `en`):** `next-intl` with `Noto Sans Bengali`, enforced `bn`/`en` key parity in Vitest, and tenant branding CSS tokens.

## Repository layout

```
SmartManpower/
├── CLAUDE.md                 # master AI-coding rules
├── AGENTS.md                 # pointer for other AI tools
├── docs/
│   ├── PRD.md                # product brief & scope
│   ├── ARCHITECTURE.md       # services, boundaries, contracts, tenancy
│   ├── DOMAIN.md             # bounded contexts, entities, invariants
│   ├── BUILD_PLAN.md         # milestones + ready-to-paste prompts
│   ├── QUALITY.md            # session pattern, DoD, review prompts
│   ├── OPEN_QUESTIONS.md     # business rules to confirm with agencies
│   ├── DECISIONS/            # ADRs, one file per decision
│   ├── API/                  # OpenAPI exports (core.openapi.json)
│   └── RUNBOOKS/
├── apps/
│   ├── core/                 # Laravel  (rules: apps/core/CLAUDE.md)
│   ├── ai/                   # FastAPI  (rules: apps/ai/CLAUDE.md)
│   └── web/                  # Next.js  (rules: apps/web/CLAUDE.md)
├── packages/
│   ├── api-client/           # generated TS client (from Laravel OpenAPI)
│   └── contracts/            # shared JSON schemas for AI jobs
├── infra/
│   ├── docker/               # Dockerfiles + nginx config
│   └── postgres/             # init (roles, extensions, test DB, RLS helpers) + checks
├── .github/workflows/ci.yml
├── docker-compose.yml
├── .env.example
└── Makefile
```

## Build progress

**Milestone 1 complete (M0–M1.5).** Next up: **Milestone 2.1 — Candidates**.

| Milestone | Status | Summary |
|---|---|---|
| M0 Repo & environment | Done | Monorepo scaffold, Docker Compose (11 services), PostgreSQL roles & `extensions` schema isolation, `smartmanpower_test` DB, CI workflow, ADR 0003 |
| M1.1 Tenancy core | Done | `tenants` & `platform_users`, `TenantMigration::enableTenantRls()`, `TenantContext::runAs()`, `BelongsToTenant`, `TenantAware` / `SetTenantForJob`, sample `branches` slice |
| M1.2 Auth & RBAC | Done | Sanctum SPA auth, login/logout, tenant-scoped password reset, encrypted TOTP 2FA + recovery codes, team-scoped Spatie RBAC (5 default roles), `GET /api/v1/me` |
| M1.3 Audit log | Done | Append-only `audit_logs` (`FORCE RLS`, `REVOKE UPDATE/DELETE`, `app.forbid_mutation()` trigger), `X-Request-Id` middleware, `AuditLogger`, `AuditRedactor`, `Auditable`, read-only `GET /api/v1/audit-logs` |
| M1.4 Platform admin & plans | Done | `EnsurePlatformAdmin` guard, atomic agency onboarding (`OnboardAgency`), plans (`NUMERIC(18,4)` + currency), entitlements, `pipeline_definitions`/`pipeline_stages` foundation, `Feature::enabled(...)` & `feature:<key>` middleware |
| M1.5 Web shell | Done | Next.js authenticated agency shell, login + TOTP 2FA challenge, capability/feature-driven sidebar, `bn`/`en` switcher, tenant branding tokens, Platform Admin UI (agency onboarding, plans, feature overrides), generated TS API client (`packages/api-client`) |

See `docs/BUILD_PLAN.md` for upcoming milestones (M2–M6).

## Getting started

Prerequisites: Docker Desktop, `make` (on Windows: Git Bash, Chocolatey or WSL), git.

1. `cp .env.example .env` and replace every `change-me-*` value (never commit `.env`).
2. `cp apps/core/.env.example apps/core/.env`, then
   `docker compose run --rm laravel-app php artisan key:generate`.
3. `make up` starts postgres (pgvector), redis, minio (`cgr.dev/chainguard/minio`), mailpit,
   laravel-app, horizon, reverb, fastapi, ai-worker, next and nginx.
4. `make migrate seed`, then `make check`.

`HTTP_PORT` defaults to `8088` so nginx does not conflict with WAMP/Apache on port `80`.

| URL | Service |
|---|---|
| http://localhost:8088 | Next.js via nginx |
| http://localhost:8088/api/v1/ping | Laravel API |
| http://localhost:8088/up | Laravel health |
| http://localhost:8025 | Mailpit |
| http://localhost:9001 | MinIO console |

FastAPI is internal only (`http://fastapi:8000` on the docker network).

### Local subdomain testing

Add these entries to your hosts file (`/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts`)
to exercise subdomain tenant resolution locally:

```text
127.0.0.1 smartmanpower.test alpha.smartmanpower.test beta.smartmanpower.test
```

### Seeded local accounts

`make seed` (idempotent) creates a platform owner, 3 plans (`starter`, `growth`, `enterprise`),
and two sample agencies with default roles, HQ branch, and a 9-stage editable recruitment pipeline:

| Account | Email | Password | Workspace / Plan |
|---|---|---|---|
| Platform Owner | `owner@smartmanpower.test` | `password` | Platform admin (`/platform`, `/api/v1/platform/*`) |
| Agency Admin | `admin@alpha.test` | `password` | `alpha.smartmanpower.test` (Growth) |
| Agency Admin | `admin@beta.test` | `password` | `beta.smartmanpower.test` (Starter) |

## Web routes & UI quickstart (`apps/web`)

| Route | Area | Access / Notes |
|---|---|---|
| `/login` | Agency | Staff login + TOTP / recovery-code 2FA challenge |
| `/` | Agency | Workspace dashboard (roles, plan entitlements, quick links) |
| `/branches` | Agency | Branch list (`branches.view`) & create dialog (`branches.manage`) |
| `/audit-logs` | Agency | Read-only filterable audit log table (`audit_logs.view`) |
| `/settings/security` | Agency | TOTP 2FA enable, confirm, recovery codes, and disable |
| `/platform/login` | Platform | Platform Owner login |
| `/platform`, `/platform/tenants` | Platform | Agencies list, **Onboard agency**, suspend/activate, feature overrides |
| `/platform/plans` | Platform | Subscription plans (`NUMERIC(18,4)` pricing) and entitlements |

**Try onboarding a third agency from the UI:**
1. Open `http://smartmanpower.test:8088/platform/login` and sign in with `owner@smartmanpower.test` / `password`.
2. On **Agencies**, click **Onboard agency**, enter a name, slug (e.g. `gamma`), plan, HQ branch details, and Agency Admin credentials, then save.
3. Add `gamma.smartmanpower.test` to your hosts file and sign in at `http://gamma.smartmanpower.test:8088/login` with the new admin account.

## Implemented API endpoints (`apps/core`)

| Area | Endpoints |
|---|---|
| Ops | `GET /up`, `GET /api/v1/ping` |
| Tenant auth | `POST /api/v1/auth/login`, `POST /api/v1/auth/two-factor-challenge`, `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`, `POST /api/v1/auth/logout` |
| Current user & 2FA | `GET /api/v1/me` (includes `user`, `tenant`, `roles`, `capabilities`, `features`), `POST /api/v1/auth/two-factor/enable`, `POST /api/v1/auth/two-factor/confirm`, `DELETE /api/v1/auth/two-factor` |
| Agency ERP | `GET/POST /api/v1/branches`, `GET/PATCH/DELETE /api/v1/branches/{branch}` |
| Audit trail | `GET /api/v1/audit-logs`, `GET /api/v1/audit-logs/{auditLog}` (read-only, `audit_logs.view`) |
| Platform admin | `POST /api/v1/platform/auth/login`, `POST /api/v1/platform/auth/logout`, `GET /api/v1/platform/me`, `GET/POST /api/v1/platform/plans`, `PATCH /api/v1/platform/plans/{plan}`, `GET/POST /api/v1/platform/tenants`, `GET/PATCH /api/v1/platform/tenants/{tenant}`, `PUT /api/v1/platform/tenants/{tenant}/feature-flags` |

## Quality, security & tooling commands

Feature tests in `apps/core` run against a dedicated PostgreSQL database (`smartmanpower_test`)
provisioned by `infra/postgres/init/05-test-db.sh` with the same `NOBYPASSRLS` runtime role
and RLS helper functions as development/production.

- `make check` — lint (Pint, Ruff, ESLint), types (Larastan L8, mypy, tsc), tests (Pest, pytest, Vitest), tenant-leakage suite, and RLS coverage check.
- `make leakage` — runs Pest `--group=tenant-leakage` (cross-tenant SQL & HTTP isolation, append-only audit logs, RBAC cache isolation, platform guard, `FeatureGate`).
- `make rls-check` — executes `infra/postgres/checks/rls_coverage.sql` (fails if any non-exempt table with `tenant_id` lacks `ENABLE` + `FORCE RLS` or a policy).
- `make api-client` — exports Laravel's OpenAPI spec (`docs/API/core.openapi.json` via Scramble) and regenerates the typed client (`packages/api-client/src/schema.d.ts`).

Per-app commands are in each app's README. Toolchain decisions: `docs/DECISIONS/0003-toolchain-and-scaffold.md`.

The original playbook is in `docs/ProbashiAI SmartManpower Vibe Coding Playbook.docx`.
