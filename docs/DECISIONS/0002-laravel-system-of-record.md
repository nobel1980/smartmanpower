# 0002. Laravel is the system of record; FastAPI is AI-only

- **Status:** Accepted
- **Date:** 2026-12-18

## Context
AI workloads (OCR, embeddings, agents) are best served by the Python ecosystem,
while business logic, auth and accounting need a single authoritative owner.

## Decision
- Laravel owns auth, tenancy, RBAC, all business entities, ledger, workflows, audit,
  billing, files metadata, WhatsApp webhooks and the public API.
- FastAPI is internal only: never exposed to browsers, never writes business tables,
  takes `tenant_id` only from a verified service JWT, and returns results via
  HMAC-signed, idempotent callbacks to `POST /internal/ai/callbacks`.
- Next.js talks only to Laravel.

## Consequences
- Clear blast radius for AI failures; all persisted data is validated by Laravel.
- Requires a maintained contract (`packages/contracts`, OpenAPI per service).
