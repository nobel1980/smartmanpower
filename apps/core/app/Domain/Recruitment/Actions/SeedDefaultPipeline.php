<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Agency\Support\RoleCatalog;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Domain\Recruitment\Models\StageTransition;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Support\Tenancy\TenantContext;

/**
 * Idempotently seeds a default editable Bangladesh overseas recruitment pipeline
 * (stages + transition rules + auto-tasks) for a newly onboarded agency.
 */
final class SeedDefaultPipeline
{
    /** @var list<array{name: string, code: string, position: int, is_terminal: bool, is_rejection: bool, color: string}> */
    private const DEFAULT_STAGES = [
        ['name' => 'Applied', 'code' => 'applied', 'position' => 1, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'slate'],
        ['name' => 'Shortlisted', 'code' => 'shortlisted', 'position' => 2, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'blue'],
        ['name' => 'Interview', 'code' => 'interview', 'position' => 3, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'indigo'],
        ['name' => 'Selected', 'code' => 'selected', 'position' => 4, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'violet'],
        ['name' => 'Medical', 'code' => 'medical', 'position' => 5, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'amber'],
        ['name' => 'Visa Processing', 'code' => 'visa_processing', 'position' => 6, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'cyan'],
        ['name' => 'BMET Clearance', 'code' => 'bmet_clearance', 'position' => 7, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'teal'],
        ['name' => 'Ticketed', 'code' => 'ticketed', 'position' => 8, 'is_terminal' => false, 'is_rejection' => false, 'color' => 'sky'],
        ['name' => 'Deployed', 'code' => 'deployed', 'position' => 9, 'is_terminal' => true, 'is_rejection' => false, 'color' => 'emerald'],
        ['name' => 'Rejected / Withdrawn', 'code' => 'rejected', 'position' => 10, 'is_terminal' => true, 'is_rejection' => true, 'color' => 'rose'],
    ];

    public function __construct(private readonly TenantContext $tenantContext) {}

    public function execute(Tenant $tenant): PipelineDefinition
    {
        return $this->tenantContext->runAs($tenant, function () use ($tenant): PipelineDefinition {
            /** @var PipelineDefinition $definition */
            $definition = PipelineDefinition::query()->firstOrCreate(
                [
                    'tenant_id' => $tenant->id,
                    'slug' => 'default-overseas',
                ],
                [
                    'name' => 'Overseas Recruitment Pipeline',
                    'is_default' => true,
                    'is_active' => true,
                ]
            );

            /** @var array<string, PipelineStage> $stageMap */
            $stageMap = [];
            foreach (self::DEFAULT_STAGES as $stage) {
                $record = PipelineStage::query()->firstOrCreate(
                    [
                        'tenant_id' => $tenant->id,
                        'pipeline_definition_id' => $definition->id,
                        'code' => $stage['code'],
                    ],
                    [
                        'name' => $stage['name'],
                        'position' => $stage['position'],
                        'is_terminal' => $stage['is_terminal'],
                        'is_rejection' => $stage['is_rejection'],
                        'color' => $stage['color'],
                    ]
                );
                $stageMap[$stage['code']] = $record;
            }

            // Seed default transitions only when the pipeline has no transitions yet so
            // subsequent re-seeds never overwrite agency customizations.
            if (! $definition->transitions()->exists()) {
                $transitions = $this->defaultTransitions();

                foreach ($transitions as $rule) {
                    $from = $stageMap[$rule['from']] ?? null;
                    $to = $stageMap[$rule['to']] ?? null;

                    if ($from === null || $to === null) {
                        continue;
                    }

                    StageTransition::query()->firstOrCreate(
                        [
                            'tenant_id' => $tenant->id,
                            'pipeline_definition_id' => $definition->id,
                            'from_stage_id' => $from->id,
                            'to_stage_id' => $to->id,
                        ],
                        [
                            'required_fields' => $rule['required_fields'],
                            'required_documents' => $rule['required_documents'],
                            'require_verified_documents' => $rule['require_verified_documents'],
                            'allowed_roles' => $rule['allowed_roles'],
                            'auto_tasks' => $rule['auto_tasks'],
                            'requires_note' => $rule['requires_note'],
                            'is_active' => true,
                        ]
                    );
                }
            }

            return $definition->load(['stages', 'transitions.fromStage', 'transitions.toStage']);
        });
    }

    /**
     * @return list<array{
     *     from: string,
     *     to: string,
     *     required_fields: list<string>,
     *     required_documents: list<string>,
     *     require_verified_documents: bool,
     *     allowed_roles: list<string>,
     *     auto_tasks: list<array{title: string, category: string, due_days: int, assigned_role: string}>,
     *     requires_note: bool
     * }>
     */
    private function defaultTransitions(): array
    {
        $forward = [
            [
                'from' => 'applied',
                'to' => 'shortlisted',
                'required_fields' => [],
                'required_documents' => [],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::RECRUITER],
                'auto_tasks' => [],
                'requires_note' => false,
            ],
            [
                'from' => 'shortlisted',
                'to' => 'interview',
                'required_fields' => [],
                'required_documents' => [],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::RECRUITER],
                'auto_tasks' => [],
                'requires_note' => false,
            ],
            [
                'from' => 'interview',
                'to' => 'selected',
                'required_fields' => [],
                'required_documents' => [],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::RECRUITER],
                'auto_tasks' => [
                    [
                        'title' => 'Collect passport copy and confirm trade documents',
                        'category' => 'intake',
                        'due_days' => 3,
                        'assigned_role' => RoleCatalog::RECRUITER,
                    ],
                ],
                'requires_note' => false,
            ],
            [
                'from' => 'selected',
                'to' => 'medical',
                'required_fields' => ['passport_no', 'passport_expiry_date'],
                'required_documents' => [DocumentTypeCatalog::PASSPORT],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::RECRUITER, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [
                    [
                        'title' => 'Schedule GAMCA medical examination',
                        'category' => 'medical',
                        'due_days' => 5,
                        'assigned_role' => RoleCatalog::PROCESSING_OFFICER,
                    ],
                ],
                'requires_note' => false,
            ],
            [
                'from' => 'medical',
                'to' => 'visa_processing',
                'required_fields' => [],
                'required_documents' => [DocumentTypeCatalog::GAMCA_MEDICAL],
                'require_verified_documents' => true,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [
                    [
                        'title' => 'Submit visa application package to embassy/employer',
                        'category' => 'visa',
                        'due_days' => 7,
                        'assigned_role' => RoleCatalog::PROCESSING_OFFICER,
                    ],
                ],
                'requires_note' => false,
            ],
            [
                'from' => 'visa_processing',
                'to' => 'bmet_clearance',
                'required_fields' => [],
                'required_documents' => [DocumentTypeCatalog::VISA],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [
                    [
                        'title' => 'Apply for BMET clearance and smart manpower card',
                        'category' => 'bmet',
                        'due_days' => 5,
                        'assigned_role' => RoleCatalog::PROCESSING_OFFICER,
                    ],
                ],
                'requires_note' => false,
            ],
            [
                'from' => 'bmet_clearance',
                'to' => 'ticketed',
                'required_fields' => [],
                'required_documents' => [DocumentTypeCatalog::BMET_CARD],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [
                    [
                        'title' => 'Issue flight ticket and schedule pre-departure briefing',
                        'category' => 'ticketing',
                        'due_days' => 3,
                        'assigned_role' => RoleCatalog::PROCESSING_OFFICER,
                    ],
                ],
                'requires_note' => false,
            ],
            [
                'from' => 'ticketed',
                'to' => 'deployed',
                'required_fields' => [],
                'required_documents' => [DocumentTypeCatalog::FLIGHT_TICKET],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [],
                'requires_note' => false,
            ],
        ];

        $rejectFrom = ['applied', 'shortlisted', 'interview', 'selected', 'medical', 'visa_processing'];
        foreach ($rejectFrom as $stageCode) {
            $forward[] = [
                'from' => $stageCode,
                'to' => 'rejected',
                'required_fields' => [],
                'required_documents' => [],
                'require_verified_documents' => false,
                'allowed_roles' => [RoleCatalog::AGENCY_ADMIN, RoleCatalog::RECRUITER, RoleCatalog::PROCESSING_OFFICER],
                'auto_tasks' => [],
                'requires_note' => true,
            ];
        }

        return $forward;
    }
}
