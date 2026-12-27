<?php

use App\Domain\Agency\Http\Controllers\AuditLogController;
use App\Domain\Agency\Http\Controllers\Auth\LoginController;
use App\Domain\Agency\Http\Controllers\Auth\LogoutController;
use App\Domain\Agency\Http\Controllers\Auth\MeController;
use App\Domain\Agency\Http\Controllers\Auth\PasswordResetController;
use App\Domain\Agency\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Domain\Agency\Http\Controllers\Auth\TwoFactorController;
use App\Domain\Agency\Http\Controllers\BranchController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (versioned).
|   M1.1 -> tenancy core + sample branches resource.
|   M1.2 -> Sanctum SPA auth, TOTP 2FA, password reset, RBAC, /api/v1/me.
| Every endpoint must authorize via Policies + team-scoped permissions.
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/ping', fn () => response()->json(['status' => 'ok']))->name('ping');

    // Public tenant-scoped auth routes.
    Route::middleware(['tenant'])->prefix('auth')->name('auth.')->group(function (): void {
        Route::post('/login', LoginController::class)->middleware('throttle:10,1')->name('login');
        Route::post('/two-factor-challenge', TwoFactorChallengeController::class)
            ->middleware('throttle:10,1')
            ->name('two-factor.challenge');
        Route::post('/forgot-password', [PasswordResetController::class, 'forgot'])
            ->middleware('throttle:5,1')
            ->name('password.forgot');
        Route::post('/reset-password', [PasswordResetController::class, 'reset'])
            ->middleware('throttle:5,1')
            ->name('password.reset');
    });

    // Authenticated tenant-scoped routes.
    Route::middleware(['tenant', 'auth:sanctum'])->group(function (): void {
        Route::get('/me', MeController::class)->name('me');

        Route::prefix('auth')->name('auth.')->group(function (): void {
            Route::post('/logout', LogoutController::class)->name('logout');
            Route::post('/two-factor/enable', [TwoFactorController::class, 'enable'])->name('two-factor.enable');
            Route::post('/two-factor/confirm', [TwoFactorController::class, 'confirm'])->name('two-factor.confirm');
            Route::delete('/two-factor', [TwoFactorController::class, 'disable'])->name('two-factor.disable');
        });

        Route::apiResource('branches', BranchController::class);
        Route::apiResource('audit-logs', AuditLogController::class)->only(['index', 'show']);
    });
});
