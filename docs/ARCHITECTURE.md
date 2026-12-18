# Architecture

## 1. Overview

```
Next.js (web, PWA)  ──HTTPS──▶  Laravel API (system of record)
Flutter (later)     ──HTTPS──▶       │
                                     ├── PostgreSQL (RLS, pgvector)
                                     ├── Redis (queues, cache, sessions, locks)
                                     ├── S3-compatible object storage
                                     │
                                     ├──HTTP + signed service JWT──▶ FastAPI (AI service)
                                     │◀── HMAC-signed callbacks ────┘
                                     │
Meta WhatsApp Cloud API ──webhook──▶ Laravel ──▶ FastAPI (agent graph)
```

```mermaid
flowchart LR
  web["Next.js (PWA)"] -->|HTTPS| core["Laravel API"]
  mobile["Flutter (later)"] -->|HTTPS| core
  core --> pg[("PostgreSQL + RLS + pgvector")]
  core --> redis[("Redis")]
  core --> s3[("S3 / MinIO")]
  core -->|"service JWT"| ai["FastAPI AI"]
  ai -->|"HMAC callback"| core
  wa["Meta WhatsApp Cloud API"] -->|webhook| core
```

## 2. Service boundaries (non-negotiable)

| Service | Owns | Must NOT |
|---|---|---|
| Laravel | Auth, tenancy, RBAC, all business entities, ledger, workflows, audit log, billing, file metadata, WhatsApp webhooks and inbox, public API | Call LLMs directly |
| FastAPI | OCR/extraction, CV parsing, embeddings, matching, LangGraph agent, LLM routing (LiteLLM), token metering | Write business tables, handle user login, expose itself to browsers |
| Next.js | UI only, talks to Laravel only | Hold secrets, talk to FastAPI directly |
| PostgreSQL | Data, RLS enforcement, vectors | — |
| Redis | Queues (Horizon), cache, rate limits, agent session state, locks | Be the only copy of anything that matters |

## 3. Laravel ↔ FastAPI contract
- Laravel calls FastAPI over internal HTTP with a short-lived **service JWT** carrying
  `tenant_id`, `user_id`, `request_id`, and `scopes`.
- Long jobs are async:
  1. Laravel creates an `ai_jobs` row.
  2. Laravel calls `POST /v1/jobs/{type}`; FastAPI returns `202` with a job id.
  3. FastAPI posts the result to Laravel `POST /internal/ai/callbacks` with an HMAC signature.
  4. Laravel validates, persists, and notifies the UI (Reverb).
- FastAPI **never** trusts a `tenant_id` from a request body — only from the verified JWT.
- Every AI response carries `confidence`, `model`, `tokens_in`, `tokens_out`, `cost_usd`, `schema_version`.
- One OpenAPI spec per service (`docs/API/`). TS client for Next.js generated from
  Laravel's spec (Scramble); HTTP client for FastAPI calls generated from its spec.
- Shared JSON schemas live in `packages/contracts/`.

```mermaid
sequenceDiagram
  participant W as Next.js
  participant L as Laravel
  participant A as FastAPI
  W->>L: Upload document
  L->>L: Create ai_jobs row
  L->>A: POST /v1/jobs/passport_extraction (service JWT)
  A-->>L: 202 {job_id}
  A->>A: Extract (MRZ, vision fallback, validate)
  A->>L: POST /internal/ai/callbacks (HMAC)
  L->>L: Verify, persist, review queue if low confidence
  L-->>W: Broadcast job status (Reverb)
```

## 4. Multi-tenancy design
- Single database, shared schema, `tenant_id UUID NOT NULL` on every tenant table.
- PostgreSQL RLS on every tenant table:
  `USING (tenant_id = current_setting('app.current_tenant')::uuid)`.
- App connects as a non-superuser role **without BYPASSRLS** (`app_runtime`).
  A separate migration role (`app_migrator`) runs migrations.
- Laravel middleware resolves the tenant (authenticated user + subdomain for web) and
  runs `SET LOCAL app.current_tenant = ?` inside each request transaction.
  Queue jobs carry `tenant_id` and set it before touching the DB.
- Eloquent `BelongsToTenant` trait adds a global scope and auto-fills `tenant_id`
  (convenience). **RLS is the actual guarantee.**
- Vector search always includes `tenant_id` in the same query as the similarity
  operator, with an index beginning with `tenant_id`.
- Object storage paths: `tenants/{tenant_id}/{domain}/{uuid}`. Signed URLs only.
- Platform-level tables (tenants, plans, platform users) are not RLS-scoped and are
  accessible only to the platform-admin guard.
- Mandatory cross-tenant leakage test suite on every PR.

## 5. Tech choices

### Laravel (PHP 8.3+, Laravel 11/12)
Sanctum (SPA cookie + token abilities) · spatie/laravel-permission (teams mode) ·
Redis + Horizon · append-only audit writer · brick/money · Form Requests + Resources ·
Pest, Larastan level 8, Pint · Scramble · Flysystem S3 · Reverb.

### FastAPI (Python 3.12)
Pydantic v2 · uv · Ruff · mypy · pytest · ARQ workers · LiteLLM ·
LangGraph (Redis checkpointer + Postgres durable checkpoint) · pgvector HNSW ·
OpenTelemetry · Langfuse.

### Next.js (14/15, App Router, TS strict)
Tailwind + shadcn/ui · TanStack Query · React Hook Form + Zod · next-intl (bn, en,
Noto Sans Bengali) · generated API client · PWA (service worker, offline queue, camera).

### Mobile
PWA first (camera capture, offline drafts, background sync). Flutter only when deep
device features, reliable background sync, or store presence are needed.

### Infra
Docker Compose for local dev: laravel-app, laravel-horizon, laravel-reverb, fastapi,
ai-worker, next, postgres (pgvector), redis, minio, mailpit, nginx.
CI: GitHub Actions (lint, types, tests, leakage tests, build). Secrets in env and a
secrets manager, never in the repo.

## 6. Database roles

| Role | Purpose |
|---|---|
| `app_migrator` | Schema owner, runs migrations |
| `app_runtime` | Laravel runtime, `NOBYPASSRLS`, no UPDATE/DELETE on ledger and audit tables |
| `ai_runtime` | FastAPI, limited to the `ai` schema |

See `infra/postgres/init/`.
