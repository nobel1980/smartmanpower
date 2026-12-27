<?php

namespace Database\Seeders;

use App\Domain\Agency\Actions\SeedTenantRoles;
use App\Domain\Agency\Models\Branch;
use App\Domain\Agency\Models\StoredFile;
use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Finance\Actions\CreateCandidateReceivable;
use App\Domain\Finance\Actions\RecordCandidateReceipt;
use App\Domain\Finance\Actions\SeedDefaultChartOfAccounts;
use App\Domain\Finance\Actions\UpsertExchangeRate;
use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Services\LedgerService;
use App\Domain\Platform\Actions\GeneratePlatformInvoice;
use App\Domain\Platform\Actions\IssuePlatformInvoice;
use App\Domain\Platform\Actions\SeedDefaultPlans;
use App\Domain\Platform\Actions\UpsertQuotaPolicy;
use App\Domain\Platform\Models\Plan;
use App\Domain\Platform\Models\PlatformInvoice;
use App\Domain\Platform\Models\PlatformUser;
use App\Domain\Platform\Models\Subscription;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Platform\Services\UsageMeteringService;
use App\Domain\Platform\Support\UsageMeterCatalog;
use App\Domain\Processing\Actions\SeedDefaultProcessingRules;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Domain\Recruitment\Actions\SeedDefaultPipeline;
use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Models\Demand;
use App\Domain\Recruitment\Models\Employer;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\SubAgent;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use App\Support\Crypto\BlindIndexer;
use App\Support\Storage\Contracts\DocumentStorage;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        // Platform owner account (non-RLS; uses `platform` guard).
        PlatformUser::query()->firstOrCreate(
            ['email' => 'owner@smartmanpower.test'],
            [
                'name' => 'Platform Owner',
                'email_verified_at' => now(),
                'password' => Hash::make('password'),
                'is_active' => true,
            ]
        );

        app(SeedDefaultPlans::class)->execute();

        $agencies = [
            [
                'name' => 'Alpha Overseas Recruiting',
                'slug' => 'alpha',
                'plan_code' => 'growth',
                'admin_name' => 'Alpha Admin',
                'admin_email' => 'admin@alpha.test',
                'branch_name' => 'Alpha Dhaka HQ',
                'branch_code' => 'DHK-HQ',
                'branch_city' => 'Dhaka',
            ],
            [
                'name' => 'Beta Global Manpower',
                'slug' => 'beta',
                'plan_code' => 'starter',
                'admin_name' => 'Beta Admin',
                'admin_email' => 'admin@beta.test',
                'branch_name' => 'Beta Chattogram HQ',
                'branch_code' => 'CGP-HQ',
                'branch_city' => 'Chattogram',
            ],
        ];

        $seedTenantRoles = app(SeedTenantRoles::class);
        $seedDefaultPipeline = app(SeedDefaultPipeline::class);
        $seedDefaultProcessingRules = app(SeedDefaultProcessingRules::class);
        $seedDefaultChartOfAccounts = app(SeedDefaultChartOfAccounts::class);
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

            $plan = Plan::query()->where('code', $agency['plan_code'])->firstOrFail();

            if (! $tenant->activeSubscription()->exists()) {
                Subscription::query()->create([
                    'tenant_id' => $tenant->id,
                    'plan_id' => $plan->id,
                    'status' => Subscription::STATUS_ACTIVE,
                    'starts_at' => now(),
                    'ends_at' => null,
                ]);
            }

            $seedTenantRoles->execute($tenant);
            $seedDefaultPipeline->execute($tenant);
            $seedDefaultProcessingRules->execute($tenant);
            $seedDefaultChartOfAccounts->execute($tenant);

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

                if ($agency['slug'] === 'alpha') {
                    $branch = Branch::query()->where('code', $agency['branch_code'])->first();
                    $agentOne = SubAgent::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'code' => 'SA-DHK-01'],
                        [
                            'name' => 'Karim Field Agency',
                            'phone' => '+8801711000001',
                            'district' => 'Dhaka',
                            'branch_id' => $branch?->id,
                            'is_active' => true,
                        ]
                    );
                    SubAgent::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'code' => 'SA-CGP-01'],
                        [
                            'name' => 'Chattogram Manpower Link',
                            'phone' => '+8801811000002',
                            'district' => 'Chattogram',
                            'branch_id' => $branch?->id,
                            'is_active' => true,
                        ]
                    );

                    $indexer = app(BlindIndexer::class);
                    $samplePassport = 'A01234567';
                    $sampleNid = '1995269123456';

                    if (! Candidate::query()->where('candidate_code', 'CND-ALPHA-0001')->exists()) {
                        $cand = Candidate::query()->create([
                            'tenant_id' => $tenant->id,
                            'candidate_code' => 'CND-ALPHA-0001',
                            'branch_id' => $branch?->id,
                            'sub_agent_id' => $agentOne->id,
                            'created_by' => $admin->id,
                            'full_name' => 'Rahim Uddin',
                            'gender' => 'male',
                            'nationality' => 'Bangladeshi',
                            'education_level' => 'SSC',
                            'primary_trade' => 'Electrician',
                            'phone' => '01712345678',
                            'phone_normalized' => $indexer->normalizePhone('01712345678'),
                            'district' => 'Cumilla',
                            'passport_no_encrypted' => $samplePassport,
                            'passport_no_bidx' => $indexer->hash($tenant->id, 'passport_no', $samplePassport),
                            'passport_no_last4' => $indexer->last4($samplePassport),
                            'passport_expiry_date' => now()->addYears(5)->toDateString(),
                            'national_id_encrypted' => $sampleNid,
                            'national_id_bidx' => $indexer->hash($tenant->id, 'national_id', $sampleNid),
                            'national_id_last4' => $indexer->last4($sampleNid),
                        ]);
                        $cand->skills()->create([
                            'tenant_id' => $tenant->id,
                            'name' => 'Industrial Wiring',
                            'level' => 'expert',
                            'years_of_experience' => 4,
                        ]);
                        $cand->experiences()->create([
                            'tenant_id' => $tenant->id,
                            'job_title' => 'Electrician',
                            'employer_name' => 'Padma Engineering',
                            'country' => 'Bangladesh',
                            'start_date' => '2021-01-01',
                        ]);
                    }

                    $seededCandidate = Candidate::query()->where('candidate_code', 'CND-ALPHA-0001')->first();

                    if ($seededCandidate !== null && ! CandidateDocument::query()
                        ->where('candidate_id', $seededCandidate->id)
                        ->where('document_type', DocumentTypeCatalog::PASSPORT)
                        ->exists()) {
                        $fileId = (string) Str::uuid();
                        $storageKey = app(DocumentStorage::class)->generateKey($tenant->id, $fileId);
                        $samplePng = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAIAAAABACAIAAADz+0rKAAAAQElEQVR42u3BAQEAAACCIP+vbkhAAQAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAAB8G9cAAAFt1g6rAAAAAElFTkSuQmCC', true) ?: '';
                        $sha256 = hash('sha256', $samplePng);

                        try {
                            Storage::disk((string) config('documents.disk', 's3'))->put($storageKey, $samplePng);
                        } catch (\Throwable) {
                            // Local MinIO may not be running during offline seeding.
                        }

                        $storedFile = StoredFile::query()->create([
                            'id' => $fileId,
                            'tenant_id' => $tenant->id,
                            'disk' => (string) config('documents.disk', 's3'),
                            'storage_key' => $storageKey,
                            'original_name' => 'rahim-passport.png',
                            'mime_type' => 'image/png',
                            'size_bytes' => strlen($samplePng),
                            'sha256' => $sha256,
                            'upload_status' => StoredFile::UPLOAD_UPLOADED,
                            'scan_status' => StoredFile::SCAN_CLEAN,
                            'scan_engine' => 'stub',
                            'scan_message' => 'OK',
                            'scanned_at' => now(),
                            'uploaded_by' => $admin->id,
                        ]);

                        CandidateDocument::query()->create([
                            'tenant_id' => $tenant->id,
                            'candidate_id' => $seededCandidate->id,
                            'file_id' => $storedFile->id,
                            'document_type' => DocumentTypeCatalog::PASSPORT,
                            'title' => 'Passport Bio Page',
                            'document_number_encrypted' => $samplePassport,
                            'document_number_last4' => $indexer->last4($samplePassport),
                            'issued_at' => now()->subYears(5)->toDateString(),
                            'expires_at' => now()->addDays(20)->toDateString(),
                            'verification_status' => CandidateDocument::STATUS_VERIFIED,
                            'verified_by' => $admin->id,
                            'verified_at' => now(),
                            'created_by' => $admin->id,
                        ]);
                    }

                    $employer = Employer::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'employer_code' => 'EMP-ALPHA-0001'],
                        [
                            'company_name' => 'Al-Riyadh Technical Contracting',
                            'country' => 'Saudi Arabia',
                            'city' => 'Riyadh',
                            'industry' => 'Engineering & Construction',
                            'license_number' => 'CR-1010456789',
                            'is_active' => true,
                            'created_by' => $admin->id,
                        ]
                    );

                    if (! $employer->contacts()->exists()) {
                        $employer->contacts()->create([
                            'tenant_id' => $tenant->id,
                            'name' => 'Faisal Al-Harbi',
                            'designation' => 'HR Director',
                            'email' => 'faisal@alriyadh-tech.example',
                            'phone' => '+966501234567',
                            'whatsapp' => '+966501234567',
                            'is_primary' => true,
                        ]);
                    }

                    $demand = Demand::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'demand_code' => 'DEM-ALPHA-0001'],
                        [
                            'employer_id' => $employer->id,
                            'branch_id' => $branch?->id,
                            'title' => 'Riyadh Metro Electrical & Plumbing Crew',
                            'destination_country' => 'Saudi Arabia',
                            'status' => Demand::STATUS_OPEN,
                            'deadline' => now()->addDays(45)->toDateString(),
                            'notes' => 'Two-year renewable contract with medical coverage.',
                            'status_changed_at' => now(),
                            'created_by' => $admin->id,
                        ]
                    );

                    if (! $demand->positions()->exists()) {
                        $demand->positions()->createMany([
                            [
                                'tenant_id' => $tenant->id,
                                'trade' => 'Electrician',
                                'quantity' => 25,
                                'filled_quantity' => 0,
                                'salary_amount' => '1800.0000',
                                'salary_currency' => 'SAR',
                                'gender_requirement' => 'male',
                                'min_age' => 22,
                                'max_age' => 42,
                                'min_experience_years' => 2,
                                'food_provided' => true,
                                'accommodation_provided' => true,
                                'overtime_provided' => true,
                                'deadline' => now()->addDays(45)->toDateString(),
                            ],
                            [
                                'tenant_id' => $tenant->id,
                                'trade' => 'Plumber',
                                'quantity' => 15,
                                'filled_quantity' => 0,
                                'salary_amount' => '1650.0000',
                                'salary_currency' => 'SAR',
                                'gender_requirement' => 'male',
                                'min_age' => 22,
                                'max_age' => 42,
                                'min_experience_years' => 2,
                                'food_provided' => true,
                                'accommodation_provided' => true,
                                'overtime_provided' => true,
                                'deadline' => now()->addDays(45)->toDateString(),
                            ],
                        ]);
                    }

                    $electricianPos = $demand->positions()->where('trade', 'Electrician')->first();
                    $defaultPipeline = PipelineDefinition::query()->where('slug', 'default-overseas')->first();
                    $initialStage = $defaultPipeline?->stages()->orderBy('position')->first();

                    if (
                        $seededCandidate !== null
                        && $electricianPos !== null
                        && $defaultPipeline !== null
                        && $initialStage !== null
                        && ! Application::query()->where('application_code', 'APP-ALPHA-0001')->exists()
                    ) {
                        $app = Application::query()->create([
                            'tenant_id' => $tenant->id,
                            'application_code' => 'APP-ALPHA-0001',
                            'candidate_id' => $seededCandidate->id,
                            'demand_id' => $demand->id,
                            'demand_position_id' => $electricianPos->id,
                            'pipeline_definition_id' => $defaultPipeline->id,
                            'current_stage_id' => $initialStage->id,
                            'branch_id' => $branch?->id,
                            'assigned_to' => $admin->id,
                            'notes' => 'Seeded sample application for pipeline preview.',
                            'stage_entered_at' => now(),
                            'created_by' => $admin->id,
                        ]);

                        ApplicationStageHistory::query()->create([
                            'tenant_id' => $tenant->id,
                            'application_id' => $app->id,
                            'from_stage_id' => null,
                            'to_stage_id' => $initialStage->id,
                            'moved_by' => $admin->id,
                            'note' => 'Initial application intake',
                            'auto_tasks_created' => [],
                            'moved_at' => now(),
                        ]);
                    }

                    $seededApp = Application::query()->where('application_code', 'APP-ALPHA-0001')->first();
                    if ($seededApp !== null) {
                        ProcessingTask::query()->firstOrCreate(
                            ['tenant_id' => $tenant->id, 'task_code' => 'PRC-ALPHA-0001'],
                            [
                                'application_id' => $seededApp->id,
                                'task_type' => ProcessingTaskCatalog::TYPE_PASSPORT,
                                'status' => ProcessingTaskCatalog::STATUS_IN_PROGRESS,
                                'title' => 'Passport custody & verification',
                                'scheduled_at' => now()->toDateString(),
                                'reference_no_encrypted' => $samplePassport,
                                'reference_no_last4' => $indexer->last4($samplePassport),
                                'metadata' => ['custody_office' => 'Dhaka HQ'],
                                'assigned_to' => $admin->id,
                                'created_by' => $admin->id,
                            ]
                        );
                        ProcessingTask::query()->firstOrCreate(
                            ['tenant_id' => $tenant->id, 'task_code' => 'PRC-ALPHA-0002'],
                            [
                                'application_id' => $seededApp->id,
                                'task_type' => ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL,
                                'status' => ProcessingTaskCatalog::STATUS_PENDING,
                                'title' => 'GAMCA / Wafid medical examination',
                                'scheduled_at' => now()->addDays(3)->toDateString(),
                                'metadata' => ['center' => 'Dhaka Approved Center'],
                                'assigned_to' => $admin->id,
                                'created_by' => $admin->id,
                            ]
                        );
                    }

                    FiscalPeriod::query()->firstOrCreate(
                        ['tenant_id' => $tenant->id, 'name' => now()->format('Y-m')],
                        [
                            'start_date' => now()->startOfMonth()->toDateString(),
                            'end_date' => now()->endOfMonth()->toDateString(),
                            'status' => FiscalPeriod::STATUS_OPEN,
                        ]
                    );

                    $bankAccount = Account::query()->where('code', '1100')->first();
                    $equityAccount = Account::query()->where('code', '3000')->first();

                    if ($bankAccount !== null && $equityAccount !== null) {
                        app(LedgerService::class)->post([
                            'entry_date' => now()->startOfMonth()->toDateString(),
                            'entry_no' => 'JE-ALPHA-0001',
                            'description' => 'Opening operating capital deposit',
                            'idempotency_key' => 'seed-alpha-opening-capital',
                            'lines' => [
                                [
                                    'account_id' => $bankAccount->id,
                                    'currency' => 'BDT',
                                    'debit' => '500000.0000',
                                    'credit' => '0.0000',
                                    'memo' => 'Initial bank deposit',
                                ],
                                [
                                    'account_id' => $equityAccount->id,
                                    'currency' => 'BDT',
                                    'debit' => '0.0000',
                                    'credit' => '500000.0000',
                                    'memo' => 'Founder capital contribution',
                                ],
                            ],
                        ], $admin);
                    }

                    $upsertRate = app(UpsertExchangeRate::class);
                    $upsertRate->execute([
                        'base_currency' => 'SAR',
                        'quote_currency' => 'BDT',
                        'rate' => '32.00000000',
                        'effective_date' => now()->startOfMonth()->toDateString(),
                        'source' => 'seed',
                    ], $admin);
                    $upsertRate->execute([
                        'base_currency' => 'USD',
                        'quote_currency' => 'BDT',
                        'rate' => '120.00000000',
                        'effective_date' => now()->startOfMonth()->toDateString(),
                        'source' => 'seed',
                    ], $admin);

                    if ($seededCandidate !== null && $bankAccount !== null && ! CandidateReceivable::query()->where('receivable_code', 'RCV-ALPHA-0001')->exists()) {
                        $receivable = app(CreateCandidateReceivable::class)->execute([
                            'receivable_code' => 'RCV-ALPHA-0001',
                            'candidate_id' => $seededCandidate->id,
                            'application_id' => $seededApp?->id,
                            'issue_date' => now()->startOfMonth()->toDateString(),
                            'currency' => 'BDT',
                            'total_amount' => '150000.0000',
                            'notes' => 'Standard overseas recruitment service package.',
                            'installments' => [
                                [
                                    'label' => 'Medical & Intake Deposit',
                                    'stage_code' => 'medical',
                                    'due_date' => now()->toDateString(),
                                    'amount' => '50000.0000',
                                ],
                                [
                                    'label' => 'Visa & Departure Balance',
                                    'stage_code' => 'visa_stamping',
                                    'due_date' => now()->addDays(30)->toDateString(),
                                    'amount' => '100000.0000',
                                ],
                            ],
                        ], $admin);

                        app(RecordCandidateReceipt::class)->execute($receivable, [
                            'receipt_no' => 'RCT-ALPHA-0001',
                            'receipt_date' => now()->toDateString(),
                            'paid_amount' => '50000.0000',
                            'paid_currency' => 'BDT',
                            'payment_method' => 'bank',
                            'deposit_account_id' => $bankAccount->id,
                            'reference_no' => 'SEED-TXN-001',
                        ], $admin);
                    }

                    CommissionRule::query()->firstOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'name' => 'Visa Stamping Sub-Agent Bonus',
                        ],
                        [
                            'sub_agent_id' => $agentOne->id,
                            'calculation_type' => CommissionRule::CALC_PER_STAGE,
                            'fixed_amount' => '15000.0000',
                            'currency' => 'BDT',
                            'trigger_stage_code' => 'visa_stamping',
                            'priority' => 10,
                            'is_active' => true,
                            'created_by' => $admin->id,
                        ]
                    );
                }
            });

            if ($agency['slug'] === 'alpha') {
                app(UpsertQuotaPolicy::class)->execute($tenant, [
                    'meter_key' => UsageMeterCatalog::METER_AI_OCR,
                    'monthly_limit' => 500,
                    'hard_cap' => false,
                    'overage_unit_price' => '5.0000',
                    'currency' => 'BDT',
                    'warn_threshold_pct' => 80,
                ]);

                $currentMonth = now()->format('Y-m');
                app(UsageMeteringService::class)->record(
                    tenant: $tenant,
                    meterKey: UsageMeterCatalog::METER_AI_OCR,
                    units: 45,
                    idempotencyKey: "seed-alpha-ai-ocr-{$currentMonth}",
                    metadata: ['source' => 'seed'],
                    periodMonth: $currentMonth,
                );

                $invoice = app(GeneratePlatformInvoice::class)->execute($tenant, $currentMonth);
                if ($invoice->status === PlatformInvoice::STATUS_DRAFT) {
                    app(IssuePlatformInvoice::class)->execute($invoice);
                }
            }
        }
    }
}
