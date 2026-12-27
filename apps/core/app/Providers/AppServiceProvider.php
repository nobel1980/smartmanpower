<?php

namespace App\Providers;

use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Policies\AuditLogPolicy;
use App\Domain\Agency\Policies\BranchPolicy;
use App\Support\Audit\AuditLog;
use App\Support\Http\RequestContext;
use App\Support\Tenancy\TenantContext;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(RequestContext::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
    }
}
