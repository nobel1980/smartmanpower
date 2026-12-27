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

## Getting started

Prerequisites: Docker Desktop, `make` (on Windows: Git Bash, Chocolatey or WSL), git.

1. `cp .env.example .env` and replace every `change-me-*` value (never commit `.env`).
2. `cp apps/core/.env.example apps/core/.env`, then
   `docker compose run --rm laravel-app php artisan key:generate`.
3. `make up` starts postgres (pgvector), redis, minio, mailpit, laravel-app,
   horizon, reverb, fastapi, ai-worker, next and nginx.
4. `make migrate seed`, then `make check`.

| URL | Service |
|---|---|
| http://localhost:8088 | Next.js via nginx |
| http://localhost:8088/api/v1/ping | Laravel API |
| http://localhost:8088/up | Laravel health |
| http://localhost:8025 | Mailpit |
| http://localhost:9001 | MinIO console |

FastAPI is internal only (`http://fastapi:8000` on the docker network).

Per-app commands are in each app's README. Toolchain decisions: `docs/DECISIONS/0003-toolchain-and-scaffold.md`.

The original playbook is in `docs/ProbashiAI SmartManpower Vibe Coding Playbook.docx`.
# probashi-ai-erp
