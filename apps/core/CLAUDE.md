# Laravel Rules (apps/core)

- Structure by domain: `app/Domain/{Recruitment,Processing,Finance,Communication,Platform}/...`
  Each domain: `Models`, `Actions`, `DTOs`, `Policies`, `Events`, `Http` (`Controllers`, `Requests`, `Resources`).
- Controllers are thin. Business logic lives in single-purpose Action classes.
- All tenant models use the `BelongsToTenant` trait AND rely on RLS.
- Authorization: Policies plus spatie permissions (team-scoped). Authorize in every controller method.
- Wrap each request in a DB transaction that runs `SET LOCAL app.current_tenant`.
- Queue jobs implement `TenantAware`: they carry `tenant_id` and set it first.
- Finance: only the `LedgerService` posts journal entries; it enforces balance, immutability, and currency.
- Use Form Requests for validation, API Resources for responses, versioned routes `/api/v1`.
- Sensitive fields use encrypted casts plus a blind-index column for search.
- Emit audit events through `AuditLogger` for create/update/delete/view of sensitive records.
- Tests: Pest. Feature test per endpoint, policy tests, tenant-leakage tests (`->group('tenant-leakage')`), ledger-balance property tests.
- Static analysis: Larastan level 8, Pint.

## Stack
PHP 8.3+, Laravel 11/12, Sanctum, spatie/laravel-permission (teams mode), Horizon,
Reverb, brick/money, Scramble, Flysystem S3, Pest, Larastan, Pint.

## Database connections
- `pgsql` → `app_runtime` (NOBYPASSRLS) — used at runtime.
- `pgsql_migrator` → `app_migrator` — used only by `php artisan migrate`.
