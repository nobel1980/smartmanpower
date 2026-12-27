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
}
