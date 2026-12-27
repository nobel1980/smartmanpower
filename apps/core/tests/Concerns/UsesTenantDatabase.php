<?php

namespace Tests\Concerns;

use App\Support\Http\RequestContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Prepares the PostgreSQL test database (smartmanpower_test).
 *
 * Uses pgsql_migrator ONLY for schema setup and truncation between tests;
 * all test assertions execute on the default `pgsql` connection (app_runtime, NOBYPASSRLS).
 * Does NOT wrap tests in an outer transaction so SET LOCAL behavior is exercised for real.
 *
 * @phpstan-ignore trait.unused
 */
trait UsesTenantDatabase
{
    protected static bool $tenantSchemaMigrated = false;

    protected function setUpUsesTenantDatabase(): void
    {
        $dbName = config('database.connections.pgsql.database');
        $migratorDbName = config('database.connections.pgsql_migrator.database');

        if ($dbName !== 'smartmanpower_test' || $migratorDbName !== 'smartmanpower_test') {
            throw new RuntimeException(
                "Refusing to run destructive test setup against [{$dbName} / {$migratorDbName}]; expected smartmanpower_test."
            );
        }

        if (! static::$tenantSchemaMigrated) {
            Artisan::call('migrate:fresh', [
                '--database' => 'pgsql_migrator',
                '--force' => true,
            ]);

            static::$tenantSchemaMigrated = true;
        }

        DB::connection('pgsql_migrator')->statement(
            'TRUNCATE TABLE ai_quota_policies, usage_events, usage_meters, platform_invoice_lines, platform_invoices, commission_payout_items, commission_payouts, commissions, commission_rules, candidate_refunds, candidate_receipts, payment_schedule_items, candidate_receivables, exchange_rates, journal_lines, journal_entries, fiscal_periods, accounts, processing_transition_rules, processing_task_attachments, processing_tasks, application_tasks, application_stage_history, applications, stage_transitions, demand_positions, demands, employer_contacts, employers, notifications, candidate_documents, files, candidate_experiences, candidate_skills, candidates, sub_agents, pipeline_stages, pipeline_definitions, feature_flags, subscriptions, plan_features, plans, audit_logs, model_has_roles, model_has_permissions, role_has_permissions, roles, permissions, branches, users, platform_users, tenants, personal_access_tokens, password_reset_tokens, sessions CASCADE'
        );

        app(TenantContext::class)->clear();
        app(RequestContext::class)->clear();

        $registrar = app(PermissionRegistrar::class);
        $registrar->setPermissionsTeamId(null);
        $cacheKey = config('permission.cache.key');
        if (is_string($cacheKey)) {
            $registrar->cacheKey = $cacheKey;
        }
        $registrar->forgetCachedPermissions();
        app('cache')->flush();
    }
}
