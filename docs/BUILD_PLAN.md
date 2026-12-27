# Build Plan and Prompts

Work in vertical slices. Always start a session with:

> Read CLAUDE.md, docs/DOMAIN.md and the app CLAUDE.md. Propose a plan before coding.

| Milestone | Weeks | Status |
|---|---|---|
| M0 Repo and environment | 1 | ☑ (see ADR 0003) |
| M1 Tenancy, auth, RBAC, audit | 2–5 | ☑ |
| M2 Core recruitment ERP | 6–14 | ☑ |
| M3 Processing and finance (→ pilot release) | 15–24 | ☑ |
| M4 AI Phase 1: extraction and CV parsing | 25–30 | ☐ |
| M5 AI Phase 2: matching and WhatsApp | 31–38 | ☐ |
| M6 Hardening and mobile | 39+ | ☐ |

---

## Milestone 0: Repo and environment (week 1)
**Goal:** `make up` starts everything.

**Prompt 0:**
```
Scaffold the monorepo described in docs/ARCHITECTURE.md. Create docker-compose with postgres (pgvector image), redis, minio, mailpit, laravel-app, horizon, fastapi, next and nginx. Add infra/postgres/init that creates three roles: app_migrator (owner), app_runtime (no BYPASSRLS), ai_runtime (limited to the ai schema). Add a Makefile with up, down, test, check, migrate, seed. Add GitHub Actions running lint, type checks and tests for all three apps. Do not add business features yet.
```
> Done: docker-compose.yml, Makefile, infra/postgres/init, CI workflow, Dockerfiles,
> and the three apps (Laravel 12, FastAPI, Next.js 15). See ADR 0003.

## Milestone 1: Tenancy, auth, RBAC, audit (weeks 2–5)

**Prompt 1.1 (tenancy core):**
```
In apps/core, implement tenants and platform users. Add a BelongsToTenant trait, tenant resolution middleware (subdomain plus authenticated user), and per-request transaction that runs SET LOCAL app.current_tenant. Write a migration helper enableTenantRls($table) that adds tenant_id, an index, ENABLE and FORCE ROW LEVEL SECURITY, and the isolation policy. Apply it to a sample branches table. Write Pest tests proving tenant B cannot read, update or delete tenant A rows even with raw SQL through the runtime role.
```

**Prompt 1.2 (auth and RBAC):**
```
Add Sanctum SPA auth, login, logout, password reset, 2FA (TOTP), and tenant-scoped roles and permissions using spatie/laravel-permission teams mode. Seed default roles: Agency Admin, Recruiter, Processing Officer, Accountant, Field Agent. Add /api/v1/me returning the user, tenant, roles and capability list.
```

**Prompt 1.3 (audit log):**
```
Implement an append-only audit_logs table (RLS-protected, no UPDATE or DELETE grants to the runtime role). Add an AuditLogger service and an Auditable trait that records create, update and delete with before/after diffs, actor, IP and request id. Redact sensitive fields.
```

**Prompt 1.4 (platform admin and plans):**
```
Build platform-admin endpoints for onboarding an agency (creates tenant, admin user, default pipeline), plans with feature entitlements, and a FeatureGate helper (Feature::enabled('ai.ocr')) that all modules use.
```

**Prompt 1.5 (web shell):**
```
In apps/web, build the authenticated shell: login, tenant-branded layout, sidebar driven by capabilities, language switcher (bn/en), and a platform-admin area. Generate the API client from the OpenAPI spec.
```

**Done when:** two seeded agencies exist, the leakage test suite is green in CI, and
the admin can onboard a third agency from the UI.

## Milestone 2: Core recruitment ERP (weeks 6–14)

**Prompt 2.1 (candidates):**
```
Implement candidates with personal info, contact, skills, experience, encrypted passport and national ID fields with blind indexes, duplicate detection (passport number, phone), branch assignment, and sub-agent attribution. Add list, search, filter, create, edit and detail views with full tests.
```

**Prompt 2.2 (documents):**
```
Implement candidate document management: upload to S3 via signed URLs, document types, expiry dates, virus-scan hook, per-role access, watermarked download, and an expiry reminder scheduler.
```

**Prompt 2.3 (employers and demands):**
```
Implement employers, contacts, demands with positions (trade, quantity, salary, requirements, deadline), attachment of demand letters, and demand status tracking.
```

**Prompt 2.4 (configurable pipeline):**
```
Implement pipeline_definitions, pipeline_stages and stage_transitions (required fields, required documents, allowed roles, auto-tasks). Add applications linking candidate to demand position, a transition endpoint that validates rules, stage history, and a Kanban UI. Seed a default Bangladesh overseas pipeline that agencies can edit.
```

**Prompt 2.5 (reports v1):**
```
Pipeline funnel, demand fill rate, document expiry, recruiter performance. Use SQL views or materialized views, tenant-safe.
```

## Milestone 3: Processing and finance (weeks 15–24)

**Prompt 3.1 (processing):**
```
Implement passports, medical (GAMCA) records, visa applications, training, fingerprint, BMET clearance, and flight tickets as processing tasks tied to applications. Each has statuses, dates, attachments, and fires pipeline auto-transitions where configured. Any rule you are unsure about goes into docs/OPEN_QUESTIONS.md.
```

**Prompt 3.2 (ledger):**
```
Implement a double-entry ledger: chart of accounts per tenant, journal entries and lines, LedgerService::post() enforcing balance per currency, immutability, reversal API, and period locking. Add property-based tests that random sequences of postings always balance. Expose trial balance and account statement endpoints.
```

**Prompt 3.3 (receivables and commissions):**
```
Candidate payment schedules and receipts, refund flow for failed visas, sub-agent commission rules (fixed, percent, per-stage), payouts, and multi-currency with stored exchange rates. All as ledger-driven events.
```

**Prompt 3.4 (platform billing):**
```
Subscription billing kept entirely separate from tenant accounting: invoices, usage metering for AI and WhatsApp, and plan enforcement.
```

> **Release a pilot to 2–3 agencies here.** Collect feedback before heavy AI work.

## Milestone 4: AI Phase 1 — extraction and CV parsing (weeks 25–30)

**Prompt 4.1 (AI service skeleton):**
```
In apps/ai, set up FastAPI with service-JWT verification, ARQ workers, LiteLLM, tenant quota checks, usage recording, health and readiness endpoints, and the HMAC callback client. In Laravel add AiGateway, the ai_jobs table, the callback endpoint, and job status broadcasting.
```

**Prompt 4.2 (passport extraction):**
```
Implement passport extraction: deterministic MRZ parsing with checksum validation, vision-LLM fallback for the visual zone, Pydantic schema, cross-validation (MRZ vs printed fields), confidence scoring. Build an eval harness over a labeled fixture set and print per-field accuracy.
```

**Prompt 4.3 (other documents):**
```
Add GAMCA medical slip, demand letter, and CV parsers using the same pattern. Add a human review queue in Laravel and a side-by-side review UI in Next.js (document image on the left, editable fields with confidence on the right).
```

**Prompt 4.4 (auto-fill flow):**
```
On upload, create an AI job, pre-fill the candidate form on completion, and require operator confirmation for low-confidence fields.
```

## Milestone 5: AI Phase 2 — matching and WhatsApp (weeks 31–38)

**Prompt 5.1 (matching):**
```
Generate embeddings for candidates and demand positions (pgvector HNSW, tenant_id first). Matching pipeline: SQL hard filters (trade, age, gender, passport validity, medical status), vector similarity, optional LLM rerank with a short explanation. Store match_runs and results. Build a Matches panel on the demand page.
```

**Prompt 5.2 (WhatsApp plumbing):**
```
In Laravel, implement Meta Cloud API webhooks with signature verification, per-tenant numbers through Embedded Signup, encrypted credentials, message storage, template management, 24-hour window tracking, and opt-in records. Build the shared inbox with assignment and real-time updates.
```

**Prompt 5.3 (agent):**
```
In apps/ai, build a LangGraph agent in Bangla, English and Banglish with allowlisted tools: get_application_status, request_document, list_missing_documents, escalate_to_human. Add an identity-verification node before any PII, guardrails against money, visa-guarantee and legal statements, Redis session state with a Postgres checkpoint, and an AI-pause toggle per conversation.
```

**Prompt 5.4 (handoff):**
```
Escalations create handoff items with SLA timers and notify operators; the operator can take over and resume the AI.
```

## Milestone 6: Hardening and mobile (weeks 39+)
PWA offline capture and sync, load testing, backup and restore drills, security
review, penetration test, data retention and deletion jobs, then evaluate Flutter
and a sub-agent portal.

---

## Next documents to write (into `docs/`)
- PRD.md: full requirements per module with user stories and acceptance criteria
- DOMAIN.md: complete entity list with fields and relationships
- Database schema: PostgreSQL DDL with RLS policies, roles, and the ledger
- API specification: Laravel endpoints and the Laravel ↔ FastAPI contract
- AI specification: extraction schemas, matching algorithm, agent graph, eval plan
- Security and compliance plan
- Test strategy and CI pipeline
- Hajj/travel module spec
