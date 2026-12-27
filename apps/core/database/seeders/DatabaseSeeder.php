<?php

namespace Database\Seeders;

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        $agencies = [
            [
                'name' => 'Alpha Overseas Recruiting',
                'slug' => 'alpha',
                'admin_name' => 'Alpha Admin',
                'admin_email' => 'admin@alpha.test',
                'branch_name' => 'Alpha Dhaka HQ',
                'branch_code' => 'DHK-HQ',
                'branch_city' => 'Dhaka',
            ],
            [
                'name' => 'Beta Global Manpower',
                'slug' => 'beta',
                'admin_name' => 'Beta Admin',
                'admin_email' => 'admin@beta.test',
                'branch_name' => 'Beta Chattogram HQ',
                'branch_code' => 'CGP-HQ',
                'branch_city' => 'Chattogram',
            ],
        ];

        $seedTenantRoles = app(SeedTenantRoles::class);
        $tenantContext = app(TenantContext::class);

        foreach ($agencies as $agency) {
            $tenant = Tenant::query()->firstOrCreate(
                ['slug' => $agency['slug']],
                [
                    'name' => $agency['name'],
                    'status' => Tenant::STATUS_ACTIVE,
                    'settings' => [],
                ]
            );

            $seedTenantRoles->execute($tenant);

            $tenantContext->runAs($tenant, function () use ($agency, $tenant): void {
                Branch::query()->firstOrCreate(
                    ['tenant_id' => $tenant->id, 'code' => $agency['branch_code']],
                    [
                        'name' => $agency['branch_name'],
                        'city' => $agency['branch_city'],
                        'is_active' => true,
                    ]
                );

                $admin = User::query()->firstOrCreate(
                    ['tenant_id' => $tenant->id, 'email' => $agency['admin_email']],
                    [
                        'name' => $agency['admin_name'],
                        'email_verified_at' => now(),
                        'password' => Hash::make('password'),
                    ]
                );

                if (! $admin->hasRole(RoleCatalog::AGENCY_ADMIN)) {
                    $admin->assignRole(RoleCatalog::AGENCY_ADMIN);
                }
            });
        }
    }
}
