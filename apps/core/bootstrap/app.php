<?php

use App\Http\Middleware\AssignRequestId;
use App\Http\Middleware\EnforceMeterQuota;
use App\Http\Middleware\EnsureFeatureEnabled;
use App\Http\Middleware\EnsurePlatformAdmin;
use App\Http\Middleware\EnsureTenantContext;
use App\Http\Middleware\ResolveTenantFromSubdomain;
use Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Routing\Middleware\SubstituteBindings;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        channels: __DIR__.'/../routes/channels.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->statefulApi();
        $middleware->prependToGroup('api', AssignRequestId::class);

        $middleware->alias([
            'platform.admin' => EnsurePlatformAdmin::class,
            'feature' => EnsureFeatureEnabled::class,
            'quota' => EnforceMeterQuota::class,
        ]);

        $middleware->appendToGroup('tenant', [
            ResolveTenantFromSubdomain::class,
            EnsureTenantContext::class,
        ]);

        // Set app.current_tenant from subdomain BEFORE Authenticate queries RLS-protected users,
        // and guarantee tenant context (plus mismatch check) BEFORE route model binding.
        // Note: Laravel's priority list keys auth middleware by AuthenticatesRequests::class.
        $middleware->prependToPriorityList(AuthenticatesRequests::class, ResolveTenantFromSubdomain::class);
        $middleware->prependToPriorityList(SubstituteBindings::class, EnsureTenantContext::class);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        //
    })->create();
