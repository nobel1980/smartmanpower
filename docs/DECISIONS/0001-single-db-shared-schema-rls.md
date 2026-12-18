# 0001. Single database, shared schema, PostgreSQL RLS for tenancy

- **Status:** Accepted
- **Date:** 2026-12-18

## Context
Many independent agencies share the platform and require strict data isolation.
A dedicated-DB tier is a non-goal for MVP.

## Decision
- One PostgreSQL database, shared schema, `tenant_id UUID NOT NULL` on every tenant table.
- RLS enabled **and forced** on every tenant table with policy
  `tenant_id = current_setting('app.current_tenant')::uuid`.
- Runtime role `app_runtime` has `NOBYPASSRLS`; migrations run as `app_migrator`.
- Laravel sets `SET LOCAL app.current_tenant` per request transaction / queue job.
- `BelongsToTenant` Eloquent scope is a convenience only.

## Consequences
- Isolation is enforced by the database even if application code forgets a scope.
- Every PR needs a cross-tenant leakage test; CI runs `make rls-check`.
- Connection pooling must use transaction-level `SET LOCAL`, never session `SET`.
