# ProbashiAI / SmartManpower

> **Multi-tenant, AI-native SaaS ERP for overseas recruitment and travel agencies.**
> Engineered with strict PostgreSQL `FORCE RLS` tenant isolation, field-level PII encryption, signed S3 document management, tamper-evident audit logging, and bilingual (`bn` / `en`) operations.

**Stack:** Laravel 12 (core ERP) · FastAPI (internal AI service) · Next.js 15 (web / PWA) · PostgreSQL 16 + pgvector · Redis · MinIO / S3 · Mailpit · Docker Compose

---

## System Architecture

Laravel is the sole system of record. Next.js communicates exclusively with Laravel via the OpenAPI-generated TypeScript client (`@smartmanpower/api-client`). FastAPI is internal-only, never exposed publicly, and never writes business tables directly.

```mermaid
flowchart LR
    Browser["Browser / PWA (bn / en)"] -->|HTTP / Sanctum Cookies| Nginx["nginx Reverse Proxy (:8088)"]
    Browser -->|Presigned PUT (Short-lived)| S3["MinIO / S3 Object Storage"]
    Nginx -->|"/api, /sanctum, /up"| Core["Laravel 12 Core API"]
    Nginx -->|"/app (WebSockets)"| Reverb["Laravel Reverb"]
    Nginx -->|"/*"| Web["Next.js 15 App Router"]
    Core -->|"app_runtime (NOBYPASSRLS)"| PG[("PostgreSQL 16 + pgvector\nFORCE RLS")]
    Core -->|"Queues / Cache / Sessions"| Redis[("Redis 7")]
    Core -->|"Signed Stream / Scan / Watermark"| S3
    Core -->|"SMTP"| Mailpit["Mailpit (:8025)"]
    Horizon["Laravel Horizon Worker"] --> Redis
    Horizon --> PG
    Horizon --> S3
    Core -.->|"Internal JWT (no public ingress)"| AI["FastAPI AI Service"]
    AI -.->|"ai_runtime (ai schema only)"| PG
```

---

## Security & Multi-Tenancy Matrix

| Control | Implementation |
|---|---|
| **Tenant isolation (DB)** | Shared schema with `tenant_id UUID NOT NULL`, `ENABLE` + `FORCE ROW LEVEL SECURITY`, composite `(tenant_id, id)` foreign keys, and `SELECT set_config('app.current_tenant', ?, true)` per transaction. Verified by CI guard `infra/postgres/checks/rls_coverage.sql`. |
| **Least-privilege DB roles** | `app_migrator` (owner, migrations only), `app_runtime` (`NOBYPASSRLS`, runtime default), `ai_runtime` (confined to `ai` + `extensions` schemas; `PUBLIC` revoked from `public`). |
| **Auth & team-scoped RBAC** | Sanctum stateful SPA cookies, encrypted TOTP 2FA + one-time recovery codes, tenant-scoped password resets, and `spatie/laravel-permission` teams mode with per-tenant cache keys (`Agency Admin`, `Recruiter`, `Processing Officer`, `Accountant`, `Field Agent`). |
| **Field-level PII protection** | Passport numbers, national IDs, and document numbers use Laravel encrypted casts at rest with tenant-scoped HMAC-SHA256 blind indexes (`BLIND_INDEX_KEY`) for exact-match search and duplicate detection. API lists mask sensitive values to `last4`. |
| **Document security pipeline** | Direct-to-S3/MinIO presigned `PUT` uploads (`tenants/{tenant_id}/documents/{uuid}`), finalize SHA-256 verification, async `TenantAware` virus-scan hook (`StubVirusScanner` with EICAR quarantine / `ClamAvVirusScanner`), per-role sensitivity access matrix, and traceable image (GD) & PDF (FPDI/FPDF) watermarking on download (`Cache-Control: no-store, private`). |
| **Tamper-evident audit trail** | `audit_logs` is append-only at 3 layers: Eloquent mutation guard, `REVOKE UPDATE, DELETE` from `app_runtime`, and `app.forbid_mutation()` PostgreSQL trigger — with automatic credential/PII redaction and `X-Request-Id` correlation. |
| **Feature entitlements** | `Feature::enabled(...)` / `feature:<key>` middleware resolves inactive-tenant fail-closed → per-tenant override → global kill-switch → active plan entitlement. |
| **Typed API contract** | Laravel exports `docs/API/core.openapi.json` via Scramble; `packages/api-client/src/schema.d.ts` is generated via `openapi-typescript`. |
| **Bilingual UI (`bn` / `en`)** | `next-intl` with `Noto Sans Bengali`, enforced `bn`/`en` key parity in Vitest, and tenant branding CSS tokens. |

---

## Build Progress

**Milestones 1, 2, and 3 complete (M0–M3.4 — ready for pilot release).** Next up: **M4 — AI Phase 1: Extraction & CV Parsing**.

| Milestone | Status | Deliverables |
|---|---|---|
| **M0** Repo & environment | Done | Monorepo scaffold, Docker Compose (11 services), PostgreSQL roles & `extensions` schema isolation, `smartmanpower_test` DB, GitHub Actions CI, ADR 0003 |
| **M1.1** Tenancy core | Done | `tenants` & `platform_users`, `TenantMigration::enableTenantRls()`, `TenantContext::runAs()`, `BelongsToTenant`, `TenantAware` / `SetTenantForJob`, `branches` vertical slice |
| **M1.2** Auth & RBAC | Done | Sanctum SPA auth, login/logout, tenant-scoped password reset, encrypted TOTP 2FA + recovery codes, team-scoped Spatie RBAC (5 default roles), `GET /api/v1/me` |
| **M1.3** Audit log | Done | Append-only `audit_logs` (`FORCE RLS`, `REVOKE UPDATE/DELETE`, `app.forbid_mutation()` trigger), `X-Request-Id`, `AuditLogger`, `AuditRedactor`, `Auditable`, `GET /api/v1/audit-logs` |
| **M1.4** Platform admin & plans | Done | `EnsurePlatformAdmin` guard, atomic agency onboarding (`OnboardAgency`), plans (`NUMERIC(18,4)` + currency), entitlements, `pipeline_definitions` / `pipeline_stages` foundation, `Feature::enabled(...)` & `feature:<key>` |
| **M1.5** Web shell | Done | Next.js agency shell, login + TOTP 2FA challenge, capability/feature-filtered sidebar, `bn`/`en` switcher, tenant branding tokens, Platform Admin UI, generated TS API client |
| **M2.1** Candidates | Done | `sub_agents`, `candidates` (soft deletes, encrypted passport & NID + blind indexes, duplicate check), `candidate_skills`, `candidate_experiences`, CRUD API & Next.js views |
| **M2.2** Candidate documents | Done | `files`, `candidate_documents`, `notifications` (`FORCE RLS`), presigned S3/MinIO uploads, finalize SHA-256 check, async `ScanUploadedFileJob` (EICAR stub + ClamAV adapter), per-role document sensitivity rules, GD/FPDI watermarked downloads, daily expiry reminder scheduler, `/documents/expiring` UI |
| **M2.3** Employers & demands | Done | `employers`, `employer_contacts`, `demands`, `demand_positions` (`NUMERIC(18,4)` salary + currency, `FORCE RLS`), demand status tracking, signed S3 demand letter upload/scan/watermarked download, RBAC & Next.js views |
| **M2.4** Configurable pipeline | Done | `stage_transitions`, `applications`, `application_stage_history`, `application_tasks` (`FORCE RLS`), editable Bangladesh overseas pipeline (10 stages + transition rules & auto-tasks), rule-validated transition API, Kanban board & pipeline settings UI |
| **M2.5** Reports v1 | Done | Tenant-safe PostgreSQL `security_invoker = true` reporting views (`pipeline-funnel`, `demand-fill-rate`, `document-expiry`, `recruiter-performance`), `/api/v1/reports/*` API & bilingual `/reports` dashboard |
| **M3.1** Processing | Done | `processing_tasks`, `processing_task_attachments`, `processing_transition_rules` (`FORCE RLS`, encrypted `reference_no` & `medical_result`), signed S3/virus-scan/watermarked attachments, configurable pipeline auto-transitions, `/processing` workspace UI & `OQ-008..010` |
| **M3.2** Double-entry ledger | Done | `accounts`, `fiscal_periods`, append-only `journal_entries` & `journal_lines` (`FORCE RLS`, 3-layer immutability, `NUMERIC(18,4)` + `bcmath`), `LedgerService::post()` per-currency balance, idempotency, reversal API, period locking, trial balance, account statements, property-based balance tests & `/finance/ledger` UI |
| **M3.3** Receivables & commissions | Done | `exchange_rates`, `candidate_receivables`, `payment_schedule_items`, `candidate_receipts`, `candidate_refunds`, `commission_rules`, `commissions`, `commission_payouts` & `commission_payout_items` (`FORCE RLS`, ledger-driven via `LedgerService`, FX clearing `3900`), auto `per_stage` commission hook on pipeline transitions, `/finance/receivables` UI & `OQ-012..013` |
| **M3.4** Platform billing & metering | Done | Strictly separated `platform_invoices`, `platform_invoice_lines`, `usage_meters`, `usage_events`, `ai_quota_policies`, `UsageMeteringService` (`idempotency_key`, hard/soft caps, `quota:<meter>` middleware), `platform:generate-invoices` command, `/platform/billing` & `/settings/billing` UIs, `OQ-014` |

See [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md) for upcoming milestones (M2.3–M6).

---

## Repository Layout

```text
SmartManpower/
├── CLAUDE.md                 # Master AI-coding & security rules
├── AGENTS.md                 # Entry point for coding agents
├── docs/
│   ├── PRD.md                # Product brief & scope
│   ├── ARCHITECTURE.md       # Services, boundaries, contracts, tenancy
│   ├── DOMAIN.md             # Bounded contexts, entities, invariants
│   ├── BUILD_PLAN.md         # Milestones + vertical slice prompts
│   ├── QUALITY.md            # Definition of done & review gates
│   ├── OPEN_QUESTIONS.md     # Unconfirmed agency business rules
│   ├── DECISIONS/            # Architecture Decision Records (ADRs)
│   └── API/                  # Exported OpenAPI spec (core.openapi.json)
├── apps/
│   ├── core/                 # Laravel 12 core API (rules: apps/core/CLAUDE.md)
│   ├── ai/                   # FastAPI AI service (rules: apps/ai/CLAUDE.md)
│   └── web/                  # Next.js 15 web/PWA (rules: apps/web/CLAUDE.md)
├── packages/
│   ├── api-client/           # Generated TypeScript client (openapi-fetch)
│   └── contracts/            # Shared JSON schemas for AI jobs
├── infra/
│   ├── docker/               # Dockerfiles (core with GD, ai, web) & nginx config
│   └── postgres/             # Init scripts (roles, extensions, test DB) & RLS check
├── .github/workflows/ci.yml  # CI: secrets scan, lint, types, RLS check, tests
├── docker-compose.yml
├── .env.example
└── Makefile
```

---

## Quickstart (Local Development)

**Prerequisites:** Docker Desktop, `git`, and `make` (on Windows: run commands via Docker Compose / PowerShell or Git Bash / WSL).

1. **Configure environment files** (never commit `.env`):
   ```bash
   cp .env.example .env
   cp apps/core/.env.example apps/core/.env
   ```
   Replace every `change-me-*` value in `.env` and ensure `S3_PUBLIC_ENDPOINT=http://localhost:9000` is set for browser presigned uploads.

2. **Generate Laravel app key:**
   ```bash
   docker compose run --rm laravel-app php artisan key:generate
   ```

3. **Start the full stack:**
   ```bash
   make up
   # or: docker compose up -d --build
   ```

4. **Run migrations, initialize MinIO bucket + CORS, and seed demo data:**
   ```bash
   docker compose exec -T laravel-app php artisan migrate --database=pgsql_migrator --force
   docker compose exec -T laravel-app php artisan storage:ensure-bucket
   docker compose exec -T laravel-app php artisan db:seed
   ```

5. **Run all quality & security checks:**
   ```bash
   make check
   ```

### Local Service URLs

`HTTP_PORT` defaults to `8088` so nginx does not conflict with WAMP/Apache on port `80`.

| Service | URL | Notes |
|---|---|---|
| Next.js Web App (via nginx) | http://localhost:8088 | Main browser entry point |
| Laravel API | http://localhost:8088/api/v1/ping | Versioned REST API |
| Laravel Health | http://localhost:8088/up | Readiness check |
| Mailpit UI | http://localhost:8025 | Captures password reset & expiry reminder emails |
| MinIO Console | http://localhost:9001 | S3 object storage UI (`http://localhost:9000` API) |
| FastAPI AI Service | *internal only* | `http://fastapi:8000` on Docker network |

### Local Subdomain Setup

Add these entries to your hosts file (`/etc/hosts` or `C:\Windows\System32\drivers\etc\hosts`) to exercise subdomain tenant resolution:

```text
127.0.0.1 smartmanpower.test alpha.smartmanpower.test beta.smartmanpower.test
```

### Seeded Accounts

`php artisan db:seed` is idempotent and provisions a platform owner, 3 plans (`starter`, `growth`, `enterprise`), and 2 agencies (each with default roles, HQ branch, and a 9-stage editable pipeline). Agency `alpha` also includes 2 sub-agents, sample candidate **Rahim Uddin** (`CND-ALPHA-0001`), and a clean expiring sample passport document.

| Account | Email | Password | Workspace / Plan |
|---|---|---|---|
| Platform Owner | `owner@smartmanpower.test` | `password` | `smartmanpower.test:8088/platform` |
| Agency Admin | `admin@alpha.test` | `password` | `alpha.smartmanpower.test:8088` (Growth) |
| Agency Admin | `admin@beta.test` | `password` | `beta.smartmanpower.test:8088` (Starter) |

---

## Web Routes (`apps/web`)

| Route | Area | Access / Description |
|---|---|---|
| `/login` | Agency | Staff login with TOTP / recovery-code 2FA challenge |
| `/` | Agency | Workspace dashboard (roles, plan entitlements, quick links) |
| `/candidates` | Agency | Searchable, filterable, paginated candidate list (`candidates.view`) |
| `/candidates/new` | Agency | Create candidate with real-time duplicate check (`candidates.create`) |
| `/candidates/[id]` | Agency | Candidate profile, PII reveal toggle, skills, experience & **Documents panel** |
| `/candidates/[id]/edit` | Agency | Edit candidate profile (`candidates.update`) |
| `/documents/expiring` | Agency | Agency-wide expiring & expired documents tracker (`documents.view`) |
| `/employers` | Agency | Overseas employers directory, nested contacts & CRUD modal (`demands.view` / `demands.manage`) |
| `/demands`, `/demands/new`, `/demands/[id]`, `/demands/[id]/edit` | Agency | Job orders, positions (`NUMERIC(18,4)` salary), status tracking & demand letter upload/download |
| `/pipeline`, `/pipeline/settings` | Agency | Configurable Kanban board, stage transitions, auto-tasks, history & rule editor (`pipeline.*`) |
| `/processing` | Agency | Passport, GAMCA medical, visa, training, fingerprint, BMET, manpower card & ticket processing (`processing.*`) |
| `/finance/ledger` | Agency | Double-entry ledger: journal entries, chart of accounts, trial balance, statements & fiscal periods (`finance.*`) |
| `/finance/receivables` | Agency | Candidate payment schedules, receipts, failed-visa refunds, sub-agent commissions, payouts & FX rates (`finance.*`) |
| `/reports` | Agency | Reports v1: pipeline funnel, demand fill rate, document expiry & recruiter performance (`reports.view`) |
| `/branches` | Agency | Branch list (`branches.view`) & create dialog (`branches.manage`) |
| `/audit-logs` | Agency | Read-only filterable audit log viewer (`audit_logs.view`) |
| `/settings/billing` | Agency | Read-only active plan, monthly AI/WhatsApp usage quotas & issued platform invoices (`settings.view`) |
| `/settings/security` | Agency | TOTP 2FA setup, confirmation, recovery codes & disable |
| `/platform/login` | Platform | Platform Owner login |
| `/platform`, `/platform/tenants` | Platform | Agencies directory, **Onboard agency**, suspend/activate & feature overrides |
| `/platform/plans` | Platform | Subscription plans (`NUMERIC(18,4)` pricing) & feature entitlements |
| `/platform/billing` | Platform | SaaS invoices, AI/WhatsApp usage meters, quota policies & subscription plan management |

---

## API Endpoints (`apps/core`)

| Area | Endpoints |
|---|---|
| **Ops** | `GET /up`, `GET /api/v1/ping` |
| **Tenant Auth** | `POST /api/v1/auth/login`, `POST /api/v1/auth/two-factor-challenge`, `POST /api/v1/auth/forgot-password`, `POST /api/v1/auth/reset-password`, `POST /api/v1/auth/logout` |
| **Profile & 2FA** | `GET /api/v1/me`, `POST /api/v1/auth/two-factor/enable`, `POST /api/v1/auth/two-factor/confirm`, `DELETE /api/v1/auth/two-factor` |
| **Branches** | `GET/POST /api/v1/branches`, `GET/PATCH/DELETE /api/v1/branches/{branch}` |
| **Candidates & Sub-Agents** | `POST /api/v1/candidates/check-duplicates`, `GET/POST /api/v1/candidates`, `GET/PUT/DELETE /api/v1/candidates/{candidate}`, `GET/POST /api/v1/sub-agents` |
| **Candidate Documents** | `GET /api/v1/documents/expiring`, `GET /api/v1/candidates/{candidate}/documents`, `POST /api/v1/candidates/{candidate}/documents/presign`, `POST /api/v1/candidates/{candidate}/documents/{document}/finalize`, `PATCH /api/v1/candidates/{candidate}/documents/{document}/verify`, `GET /api/v1/candidates/{candidate}/documents/{document}/download`, `DELETE /api/v1/candidates/{candidate}/documents/{document}` |
| **Employers & Demands** | `GET/POST /api/v1/employers`, `GET/PUT/DELETE /api/v1/employers/{employer}`, `GET/POST /api/v1/demands`, `GET/PUT/DELETE /api/v1/demands/{demand}`, `PATCH /api/v1/demands/{demand}/status`, `POST /api/v1/demands/{demand}/letter/presign`, `POST /api/v1/demands/{demand}/letter/finalize`, `GET /api/v1/demands/{demand}/letter/download` |
| **Pipeline & Applications** | `GET/POST /api/v1/pipelines`, `GET/PUT /api/v1/pipelines/{pipeline}`, `GET/POST /api/v1/applications`, `GET/DELETE /api/v1/applications/{application}`, `POST /api/v1/applications/{application}/transition`, `PATCH /api/v1/applications/{application}/tasks/{task}` |
| **Reports v1** | `GET /api/v1/reports/pipeline-funnel`, `GET /api/v1/reports/demand-fill-rate`, `GET /api/v1/reports/document-expiry`, `GET /api/v1/reports/recruiter-performance` |
| **Processing** | `GET/POST /api/v1/processing/tasks`, `GET/PUT/DELETE /api/v1/processing/tasks/{task}`, `POST /api/v1/processing/tasks/{task}/attachments/presign`, `POST /api/v1/processing/tasks/{task}/attachments/{attachment}/finalize`, `GET /api/v1/processing/tasks/{task}/attachments/{attachment}/download`, `GET/PUT /api/v1/processing/transition-rules` |
| **Finance Ledger** | `GET/POST /api/v1/finance/accounts`, `GET/PUT /api/v1/finance/accounts/{account}`, `GET /api/v1/finance/accounts/{account}/statement`, `GET/POST /api/v1/finance/journal-entries`, `GET /api/v1/finance/journal-entries/{journalEntry}`, `POST /api/v1/finance/journal-entries/{journalEntry}/reverse`, `GET/POST /api/v1/finance/periods`, `POST /api/v1/finance/periods/{period}/lock`, `POST /api/v1/finance/periods/{period}/unlock`, `GET /api/v1/finance/trial-balance` |
| **Receivables & Commissions** | `GET/POST /api/v1/finance/exchange-rates`, `GET/POST /api/v1/finance/receivables`, `GET /api/v1/finance/receivables/{receivable}`, `POST /api/v1/finance/receivables/{receivable}/receipts`, `POST /api/v1/finance/receivables/{receivable}/recognize`, `GET/POST /api/v1/finance/refunds`, `POST /api/v1/finance/refunds/{refund}/approve`, `POST /api/v1/finance/refunds/{refund}/pay`, `GET/POST/PUT /api/v1/finance/commission-rules`, `GET/POST /api/v1/finance/commissions`, `POST /api/v1/finance/commissions/{commission}/reverse`, `GET/POST /api/v1/finance/payouts` |
| **Audit Trail** | `GET /api/v1/audit-logs`, `GET /api/v1/audit-logs/{auditLog}` (read-only, `audit_logs.view`) |
| **Platform Admin** | `POST /api/v1/platform/auth/login`, `POST /api/v1/platform/auth/logout`, `GET /api/v1/platform/me`, `GET/POST /api/v1/platform/plans`, `PATCH /api/v1/platform/plans/{plan}`, `GET/POST /api/v1/platform/tenants`, `GET/PATCH /api/v1/platform/tenants/{tenant}`, `PUT /api/v1/platform/tenants/{tenant}/feature-flags`, `PATCH /api/v1/platform/tenants/{tenant}/subscription`, `PUT /api/v1/platform/tenants/{tenant}/quota-policies`, `GET /api/v1/platform/usage`, `POST /api/v1/platform/usage/record`, `GET /api/v1/platform/invoices`, `POST /api/v1/platform/invoices/generate`, `GET /api/v1/platform/invoices/{invoice}`, `POST /api/v1/platform/invoices/{invoice}/issue`, `POST /api/v1/platform/invoices/{invoice}/pay`, `POST /api/v1/platform/invoices/{invoice}/void` |
| **Agency Billing** | `GET /api/v1/billing/summary` (read-only active plan, quotas & non-draft platform invoices; `settings.view`) |

### Document Access & Sensitivity Matrix

| Document Category | Types | Allowed Roles |
|---|---|---|
| **Standard intake** | `passport`, `national_id`, `photo`, `training_certificate`, `flight_ticket`, `cv`, `other` | Agency Admin, Processing Officer, Recruiter, Field Agent |
| **Processing** | `police_clearance`, `visa`, `bmet_card` | Agency Admin, Processing Officer, Recruiter *(blocked for Field Agent)* |
| **Medical** | `gamca_medical` | Agency Admin, Processing Officer *(blocked for Recruiter & Field Agent)* |
| **Verification / Deletion** | Verify/reject (`documents.verify`) · Delete (`documents.delete`) | Verify: Agency Admin, Processing Officer · Delete: Agency Admin *(Accountant has no document access)* |

---

## Quality Gates & Maintenance Commands

Feature tests in `apps/core` execute against `smartmanpower_test` (PostgreSQL 16) using the `NOBYPASSRLS` runtime role — never SQLite.

| Command | Purpose |
|---|---|
| `make check` | Runs lint (Pint, Ruff, ESLint), type checks (Larastan L8, mypy, tsc), tests (Pest, pytest, Vitest), tenant-leakage suite & RLS coverage check |
| `make leakage` | Runs Pest `--group=tenant-leakage` (cross-tenant SQL & HTTP isolation, append-only audit logs, RBAC cache isolation, document quarantine & scheduler isolation) |
| `make rls-check` | Runs [infra/postgres/checks/rls_coverage.sql](infra/postgres/checks/rls_coverage.sql) (fails if any non-exempt table with `tenant_id` lacks `ENABLE` + `FORCE RLS` or a policy) |
| `make api-client` | Exports Laravel OpenAPI (`docs/API/core.openapi.json`) via Scramble and regenerates `packages/api-client/src/schema.d.ts` |
| `php artisan storage:ensure-bucket` | Creates the S3/MinIO bucket and applies local CORS rules for direct browser presigned uploads |
| `php artisan documents:send-expiry-reminders` | Manually triggers the daily scheduled expiry reminder dispatcher across all active tenants |

---

## Documentation Index

- [docs/PRD.md](docs/PRD.md) — Product requirements & scope
- [docs/ARCHITECTURE.md](docs/ARCHITECTURE.md) — Service boundaries, contracts & tenancy design
- [docs/DOMAIN.md](docs/DOMAIN.md) — Bounded contexts, schema reference & invariants
- [docs/BUILD_PLAN.md](docs/BUILD_PLAN.md) — Milestones & vertical slice build plan
- [docs/DECISIONS/0003-toolchain-and-scaffold.md](docs/DECISIONS/0003-toolchain-and-scaffold.md) — Toolchain & scaffold ADR
- [docs/OPEN_QUESTIONS.md](docs/OPEN_QUESTIONS.md) — Open business rules to confirm with pilot agencies
