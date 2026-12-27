<?php

namespace Database\Factories;

use App\Domain\Platform\Models\Tenant;
use App\Domain\Processing\Models\ProcessingTask;
use App\Domain\Processing\Support\ProcessingTaskCatalog;
use App\Domain\Recruitment\Models\Application;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<ProcessingTask>
 */
class ProcessingTaskFactory extends Factory
{
    protected $model = ProcessingTask::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'task_code' => 'PRC-'.now()->format('Ymd').'-'.Str::upper(Str::random(4)),
            'application_id' => Application::factory(),
            'task_type' => ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL,
            'status' => ProcessingTaskCatalog::STATUS_PENDING,
            'title' => ProcessingTaskCatalog::defaultTitle(ProcessingTaskCatalog::TYPE_GAMCA_MEDICAL),
            'scheduled_at' => now()->addDays(2)->toDateString(),
            'metadata' => [],
        ];
    }
}
