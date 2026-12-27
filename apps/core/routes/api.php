<?php

use App\Domain\Agency\Http\Controllers\AuditLogController;
use App\Domain\Agency\Http\Controllers\Auth\LoginController;
use App\Domain\Agency\Http\Controllers\Auth\LogoutController;
use App\Domain\Agency\Http\Controllers\Auth\MeController;
use App\Domain\Agency\Http\Controllers\Auth\PasswordResetController;
use App\Domain\Agency\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Domain\Agency\Http\Controllers\Auth\TwoFactorController;
use App\Domain\Agency\Http\Controllers\BranchController;
use App\Domain\Finance\Http\Controllers\AccountController;
use App\Domain\Finance\Http\Controllers\CandidateReceivableController;
use App\Domain\Finance\Http\Controllers\CandidateRefundController;
use App\Domain\Finance\Http\Controllers\CommissionController;
use App\Domain\Finance\Http\Controllers\CommissionPayoutController;
use App\Domain\Finance\Http\Controllers\CommissionRuleController;
use App\Domain\Finance\Http\Controllers\ExchangeRateController;
use App\Domain\Finance\Http\Controllers\FiscalPeriodController;
use App\Domain\Finance\Http\Controllers\JournalEntryController;
use App\Domain\Finance\Http\Controllers\LedgerReportController;
use App\Domain\Platform\Http\Controllers\PlanController;
use App\Domain\Platform\Http\Controllers\PlatformAuthController;
use App\Domain\Platform\Http\Controllers\PlatformBillingController;
use App\Domain\Platform\Http\Controllers\TenantBillingController;
use App\Domain\Platform\Http\Controllers\TenantController;
use App\Domain\Processing\Http\Controllers\ProcessingTaskController;
use App\Domain\Processing\Http\Controllers\ProcessingTransitionRuleController;
use App\Domain\Recruitment\Http\Controllers\ApplicationController;
use App\Domain\Recruitment\Http\Controllers\CandidateController;
use App\Domain\Recruitment\Http\Controllers\CandidateDocumentController;
use App\Domain\Recruitment\Http\Controllers\DemandController;
use App\Domain\Recruitment\Http\Controllers\EmployerController;
use App\Domain\Recruitment\Http\Controllers\PipelineController;
use App\Domain\Recruitment\Http\Controllers\ReportController;
use App\Domain\Recruitment\Http\Controllers\SubAgentController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API v1 (versioned).
|   M1.1 -> tenancy core + sample branches resource.
|   M1.2 -> Sanctum SPA auth, TOTP 2FA, password reset, RBAC, /api/v1/me.
|   M1.3 -> append-only RLS audit log + read-only /api/v1/audit-logs.
|   M1.4 -> platform admin, agency onboarding, plans, FeatureGate.
|--------------------------------------------------------------------------
*/
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/ping', fn () => response()->json(['status' => 'ok']))->name('ping');

    // Platform-admin routes (non-RLS; restricted strictly to PlatformUser).
    Route::prefix('platform')->name('platform.')->group(function (): void {
        Route::post('/auth/login', [PlatformAuthController::class, 'login'])
            ->middleware('throttle:10,1')
            ->name('auth.login');

        Route::middleware(['platform.admin'])->group(function (): void {
            Route::post('/auth/logout', [PlatformAuthController::class, 'logout'])->name('auth.logout');
            Route::get('/me', [PlatformAuthController::class, 'me'])->name('me');

            Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
            Route::post('/plans', [PlanController::class, 'store'])->name('plans.store');
            Route::patch('/plans/{plan}', [PlanController::class, 'update'])->name('plans.update');

            Route::get('/tenants', [TenantController::class, 'index'])->name('tenants.index');
            Route::post('/tenants', [TenantController::class, 'store'])->name('tenants.store');
            Route::get('/tenants/{tenant}', [TenantController::class, 'show'])->name('tenants.show');
            Route::patch('/tenants/{tenant}', [TenantController::class, 'update'])->name('tenants.update');
            Route::put('/tenants/{tenant}/feature-flags', [TenantController::class, 'setFeatureFlag'])
                ->name('tenants.feature-flags.set');

            Route::patch('/tenants/{tenant}/subscription', [PlatformBillingController::class, 'updateSubscription'])
                ->name('tenants.subscription.update');
            Route::put('/tenants/{tenant}/quota-policies', [PlatformBillingController::class, 'upsertQuotaPolicy'])
                ->name('tenants.quota-policies.upsert');

            Route::get('/usage', [PlatformBillingController::class, 'usageIndex'])->name('usage.index');
            Route::post('/usage/record', [PlatformBillingController::class, 'recordUsage'])->name('usage.record');

            Route::get('/invoices', [PlatformBillingController::class, 'invoicesIndex'])->name('invoices.index');
            Route::post('/invoices/generate', [PlatformBillingController::class, 'generateInvoice'])->name('invoices.generate');
            Route::get('/invoices/{invoice}', [PlatformBillingController::class, 'showInvoice'])->name('invoices.show');
            Route::post('/invoices/{invoice}/issue', [PlatformBillingController::class, 'issueInvoice'])->name('invoices.issue');
            Route::post('/invoices/{invoice}/pay', [PlatformBillingController::class, 'payInvoice'])->name('invoices.pay');
            Route::post('/invoices/{invoice}/void', [PlatformBillingController::class, 'voidInvoice'])->name('invoices.void');
        });
    });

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

        Route::post('/candidates/check-duplicates', [CandidateController::class, 'checkDuplicates'])
            ->name('candidates.check-duplicates');
        Route::apiResource('candidates', CandidateController::class);
        Route::apiResource('sub-agents', SubAgentController::class)->only(['index', 'store']);

        Route::get('/documents/expiring', [CandidateDocumentController::class, 'expiring'])
            ->name('documents.expiring');
        Route::get('/candidates/{candidate}/documents', [CandidateDocumentController::class, 'index'])
            ->name('candidates.documents.index');
        Route::post('/candidates/{candidate}/documents/presign', [CandidateDocumentController::class, 'presign'])
            ->name('candidates.documents.presign');
        Route::post('/candidates/{candidate}/documents/{document}/finalize', [CandidateDocumentController::class, 'finalize'])
            ->name('candidates.documents.finalize');
        Route::patch('/candidates/{candidate}/documents/{document}/verify', [CandidateDocumentController::class, 'verify'])
            ->name('candidates.documents.verify');
        Route::get('/candidates/{candidate}/documents/{document}/download', [CandidateDocumentController::class, 'download'])
            ->name('candidates.documents.download');
        Route::delete('/candidates/{candidate}/documents/{document}', [CandidateDocumentController::class, 'destroy'])
            ->name('candidates.documents.destroy');

        Route::apiResource('employers', EmployerController::class);
        Route::apiResource('demands', DemandController::class);
        Route::patch('/demands/{demand}/status', [DemandController::class, 'updateStatus'])
            ->name('demands.status.update');
        Route::post('/demands/{demand}/letter/presign', [DemandController::class, 'presignLetter'])
            ->name('demands.letter.presign');
        Route::post('/demands/{demand}/letter/finalize', [DemandController::class, 'finalizeLetter'])
            ->name('demands.letter.finalize');
        Route::get('/demands/{demand}/letter/download', [DemandController::class, 'downloadLetter'])
            ->name('demands.letter.download');

        Route::apiResource('pipelines', PipelineController::class)->only(['index', 'show', 'store', 'update']);
        Route::apiResource('applications', ApplicationController::class)->only(['index', 'show', 'store', 'destroy']);
        Route::post('/applications/{application}/transition', [ApplicationController::class, 'transition'])
            ->name('applications.transition');
        Route::patch('/applications/{application}/tasks/{task}', [ApplicationController::class, 'updateTask'])
            ->name('applications.tasks.update');

        Route::prefix('reports')->name('reports.')->group(function (): void {
            Route::get('/pipeline-funnel', [ReportController::class, 'pipelineFunnel'])->name('pipeline-funnel');
            Route::get('/demand-fill-rate', [ReportController::class, 'demandFillRate'])->name('demand-fill-rate');
            Route::get('/document-expiry', [ReportController::class, 'documentExpiry'])->name('document-expiry');
            Route::get('/recruiter-performance', [ReportController::class, 'recruiterPerformance'])->name('recruiter-performance');
        });

        Route::prefix('processing')->name('processing.')->group(function (): void {
            Route::get('/tasks', [ProcessingTaskController::class, 'index'])->name('tasks.index');
            Route::post('/tasks', [ProcessingTaskController::class, 'store'])->name('tasks.store');
            Route::get('/tasks/{task}', [ProcessingTaskController::class, 'show'])->name('tasks.show');
            Route::put('/tasks/{task}', [ProcessingTaskController::class, 'update'])->name('tasks.update');
            Route::delete('/tasks/{task}', [ProcessingTaskController::class, 'destroy'])->name('tasks.destroy');
            Route::post('/tasks/{task}/attachments/presign', [ProcessingTaskController::class, 'presignAttachment'])
                ->name('tasks.attachments.presign');
            Route::post('/tasks/{task}/attachments/{attachment}/finalize', [ProcessingTaskController::class, 'finalizeAttachment'])
                ->name('tasks.attachments.finalize');
            Route::get('/tasks/{task}/attachments/{attachment}/download', [ProcessingTaskController::class, 'downloadAttachment'])
                ->name('tasks.attachments.download');
            Route::get('/transition-rules', [ProcessingTransitionRuleController::class, 'index'])->name('transition-rules.index');
            Route::put('/transition-rules', [ProcessingTransitionRuleController::class, 'update'])->name('transition-rules.update');
        });

        Route::prefix('finance')->name('finance.')->group(function (): void {
            Route::get('/accounts', [AccountController::class, 'index'])->name('accounts.index');
            Route::post('/accounts', [AccountController::class, 'store'])->name('accounts.store');
            Route::get('/accounts/{account}', [AccountController::class, 'show'])->name('accounts.show');
            Route::put('/accounts/{account}', [AccountController::class, 'update'])->name('accounts.update');
            Route::get('/accounts/{account}/statement', [LedgerReportController::class, 'accountStatement'])
                ->name('accounts.statement');

            Route::get('/journal-entries', [JournalEntryController::class, 'index'])->name('journal-entries.index');
            Route::post('/journal-entries', [JournalEntryController::class, 'store'])->name('journal-entries.store');
            Route::get('/journal-entries/{journalEntry}', [JournalEntryController::class, 'show'])->name('journal-entries.show');
            Route::post('/journal-entries/{journalEntry}/reverse', [JournalEntryController::class, 'reverse'])
                ->name('journal-entries.reverse');

            Route::get('/periods', [FiscalPeriodController::class, 'index'])->name('periods.index');
            Route::post('/periods', [FiscalPeriodController::class, 'store'])->name('periods.store');
            Route::post('/periods/{period}/lock', [FiscalPeriodController::class, 'lock'])->name('periods.lock');
            Route::post('/periods/{period}/unlock', [FiscalPeriodController::class, 'unlock'])->name('periods.unlock');

            Route::get('/trial-balance', [LedgerReportController::class, 'trialBalance'])->name('trial-balance');

            Route::get('/exchange-rates', [ExchangeRateController::class, 'index'])->name('exchange-rates.index');
            Route::post('/exchange-rates', [ExchangeRateController::class, 'store'])->name('exchange-rates.store');

            Route::get('/receivables', [CandidateReceivableController::class, 'index'])->name('receivables.index');
            Route::post('/receivables', [CandidateReceivableController::class, 'store'])->name('receivables.store');
            Route::get('/receivables/{receivable}', [CandidateReceivableController::class, 'show'])->name('receivables.show');
            Route::post('/receivables/{receivable}/receipts', [CandidateReceivableController::class, 'recordReceipt'])
                ->name('receivables.receipts.store');
            Route::post('/receivables/{receivable}/recognize', [CandidateReceivableController::class, 'recognize'])
                ->name('receivables.recognize');

            Route::get('/refunds', [CandidateRefundController::class, 'index'])->name('refunds.index');
            Route::post('/refunds', [CandidateRefundController::class, 'store'])->name('refunds.store');
            Route::post('/refunds/{refund}/approve', [CandidateRefundController::class, 'approve'])->name('refunds.approve');
            Route::post('/refunds/{refund}/pay', [CandidateRefundController::class, 'pay'])->name('refunds.pay');

            Route::get('/commission-rules', [CommissionRuleController::class, 'index'])->name('commission-rules.index');
            Route::post('/commission-rules', [CommissionRuleController::class, 'store'])->name('commission-rules.store');
            Route::put('/commission-rules/{commissionRule}', [CommissionRuleController::class, 'update'])->name('commission-rules.update');

            Route::get('/commissions', [CommissionController::class, 'index'])->name('commissions.index');
            Route::post('/commissions', [CommissionController::class, 'store'])->name('commissions.store');
            Route::post('/commissions/{commission}/reverse', [CommissionController::class, 'reverse'])->name('commissions.reverse');

            Route::get('/payouts', [CommissionPayoutController::class, 'index'])->name('payouts.index');
            Route::post('/payouts', [CommissionPayoutController::class, 'store'])->name('payouts.store');
        });

        Route::get('/billing/summary', [TenantBillingController::class, 'summary'])->name('billing.summary');
    });
});
