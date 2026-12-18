# ProbashiAI / SmartManpower

Multi-tenant, AI-native overseas recruitment and travel ERP.

**Stack:** Laravel (core ERP) · FastAPI (AI) · Next.js (web) · PostgreSQL + pgvector · Redis · PWA first, Flutter later.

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
│   ├── API/                  # OpenAPI exports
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
│   └── postgres/             # init (roles, extensions, RLS helpers) + checks
├── .github/workflows/ci.yml
├── docker-compose.yml
├── .env.example
└── Makefile
```

## Getting started (Milestone 0)

1. `cp .env.example .env` and fill in secrets (never commit `.env`).
2. Scaffold the apps (see `docs/BUILD_PLAN.md` → Milestone 0):
   - `apps/core`: `composer create-project laravel/laravel apps/core`
   - `apps/ai`: `uv init apps/ai` (Python 3.12, FastAPI)
   - `apps/web`: `npx create-next-app@latest apps/web --ts --app --tailwind`
   Keep each app's existing `CLAUDE.md`.
3. `make up` — starts postgres (pgvector), redis, minio, mailpit, laravel-app,
   horizon, reverb, fastapi, ai-worker, next and nginx.
4. `make migrate seed`, then `make check`.

The original playbook is in `docs/ProbashiAI SmartManpower Vibe Coding Playbook.docx`.
# probashi-ai-erp
