<?php

namespace App\Providers;

use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Policies\AuditLogPolicy;
use App\Domain\Agency\Policies\BranchPolicy;
use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CandidateRefund;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\CommissionPayout;
use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Policies\FinancePolicy;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Policies\ProcessingTaskPolicy;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\SubAgent;
use App\Domain\Recruitment\Policies\ApplicationPolicy;
use App\Domain\Recruitment\Policies\CandidateDocumentPolicy;
use App\Domain\Recruitment\Policies\CandidatePolicy;
use App\Domain\Recruitment\Policies\DemandPolicy;
use App\Domain\Recruitment\Policies\EmployerPolicy;
use App\Domain\Recruitment\Policies\PipelineDefinitionPolicy;
use App\Domain\Recruitment\Policies\SubAgentPolicy;
use App\Support\Audit\AuditLog;
use App\Support\Crypto\BlindIndexer;
use App\Support\Features\FeatureGate;
use App\Support\Http\RequestContext;
use App\Support\Storage\ClamAvVirusScanner;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Storage\Contracts\VirusScanner;
use App\Support\Storage\S3DocumentStorage;
use App\Support\Storage\StubVirusScanner;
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
        $this->app->scoped(FeatureGate::class);
        $this->app->singleton(BlindIndexer::class);
        $this->app->singleton(DocumentStorage::class, S3DocumentStorage::class);
        $this->app->singleton(VirusScanner::class, function (): VirusScanner {
            $driver = (string) config('documents.virus_scanner', 'stub');

            if ($driver === 'clamav') {
                return new ClamAvVirusScanner(
                    host: (string) config('documents.clamav.host', 'clamav'),
                    port: (int) config('documents.clamav.port', 3310),
                    timeout: (int) config('documents.clamav.timeout', 10),
                );
            }

            return new StubVirusScanner;
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);
        Gate::policy(AuditLog::class, AuditLogPolicy::class);
        Gate::policy(Candidate::class, CandidatePolicy::class);
        Gate::policy(CandidateDocument::class, CandidateDocumentPolicy::class);
        Gate::policy(Employer::class, EmployerPolicy::class);
        Gate::policy(Demand::class, DemandPolicy::class);
        Gate::policy(PipelineDefinition::class, PipelineDefinitionPolicy::class);
        Gate::policy(Application::class, ApplicationPolicy::class);
        Gate::policy(ProcessingTask::class, ProcessingTaskPolicy::class);
        Gate::policy(SubAgent::class, SubAgentPolicy::class);
        Gate::policy(Account::class, FinancePolicy::class);
        Gate::policy(JournalEntry::class, FinancePolicy::class);
        Gate::policy(FiscalPeriod::class, FinancePolicy::class);
        Gate::policy(ExchangeRate::class, FinancePolicy::class);
        Gate::policy(CandidateReceivable::class, FinancePolicy::class);
        Gate::policy(CandidateRefund::class, FinancePolicy::class);
        Gate::policy(CommissionRule::class, FinancePolicy::class);
        Gate::policy(Commission::class, FinancePolicy::class);
        Gate::policy(CommissionPayout::class, FinancePolicy::class);
    }
}
