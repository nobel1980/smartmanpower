# SmartManpower: Master Rules

## What this is
Multi-tenant SaaS ERP for overseas recruitment agencies (ProbashiAI / SmartManpower).
Laravel is the system of record. FastAPI does AI only. Next.js is UI only.

## Absolute rules
1. Every tenant table has `tenant_id` and a PostgreSQL RLS policy. No exceptions.
2. Never bypass RLS. The app DB role has no `BYPASSRLS`.
3. Next.js talks only to Laravel. FastAPI is never exposed publicly.
4. FastAPI never writes business tables. It returns results via signed callbacks.
5. Money is `NUMERIC(18,4)` plus currency. Never floats. Ledger entries are immutable.
6. Pipeline stages and statuses are configurable data, never hardcoded enums.
7. PII (passport no., national ID, medical) is encrypted at field level and never logged.
8. No secrets in code, prompts, or logs.
9. Every feature ships with tests, including a cross-tenant leakage test.
10. Every user-facing string goes through i18n (`bn` and `en`).

## Workflow
- Before coding: read `docs/DOMAIN.md` and the relevant app `CLAUDE.md`
  (`apps/core`, `apps/ai`, `apps/web`).
- For any non-trivial change: write a short plan first, wait for approval, then implement.
- Small PRs: one vertical slice (migration + model + policy + API + test + UI).
- Record architectural decisions in `docs/DECISIONS/NNNN-title.md`.
- Run `make check` (lint, types, tests) before declaring done.
- Follow the build order in `docs/BUILD_PLAN.md` and the gates in `docs/QUALITY.md`.

## When unsure
Ask. Do not invent business rules for visa, medical, BMET, or accounting.
Flag them as OPEN QUESTIONS in `docs/OPEN_QUESTIONS.md`.
