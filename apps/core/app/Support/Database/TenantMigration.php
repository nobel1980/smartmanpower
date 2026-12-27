<?php

namespace App\Support\Database;

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use InvalidArgumentException;

/**
 * Base migration for tenant-scoped tables.
 *
 * Call $this->enableTenantRls('table_name') after Schema::create(...) to add
 * tenant_id (FK -> tenants.id), supporting indexes, ENABLE + FORCE ROW LEVEL
 * SECURITY, and the app.tenant_isolation policy.
 */
abstract class TenantMigration extends Migration
{
    protected function enableTenantRls(string $table): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name for RLS: {$table}");
        }

        $connection = $this->getConnection();
        $schema = Schema::connection($connection);

        if (! $schema->hasColumn($table, 'tenant_id')) {
            $hasId = $schema->hasColumn($table, 'id');

            $schema->table($table, function (Blueprint $blueprint) use ($hasId): void {
                $blueprint->foreignUuid('tenant_id')
                    ->constrained('tenants')
                    ->restrictOnDelete();
                $blueprint->index('tenant_id');

                if ($hasId) {
                    $blueprint->unique(['tenant_id', 'id']);
                }
            });
        }

        DB::connection($connection)->statement('SELECT app.enable_tenant_rls(?::regclass)', [$table]);
    }

    /**
     * Make a table append-only: attach the app.forbid_mutation() trigger and
     * revoke UPDATE/DELETE from the runtime database role.
     */
    protected function makeAppendOnly(string $table): void
    {
        if (preg_match('/^[a-z_][a-z0-9_]*$/', $table) !== 1) {
            throw new InvalidArgumentException("Invalid table name for append-only: {$table}");
        }

        $runtimeRole = config('database.connections.pgsql.username', 'app_runtime');

        if (! is_string($runtimeRole) || preg_match('/^[a-z_][a-z0-9_]*$/', $runtimeRole) !== 1) {
            throw new InvalidArgumentException('Invalid runtime database role name.');
        }

        $connection = $this->getConnection();
        DB::connection($connection)->statement('SELECT app.make_append_only(?::regclass)', [$table]);
        DB::connection($connection)->statement(sprintf('REVOKE UPDATE, DELETE ON TABLE %s FROM "%s"', $table, $runtimeRole));
    }
}
