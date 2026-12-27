<?php

namespace App\Domain\Recruitment\Actions;

use App\Domain\Recruitment\Models\Application;
use App\Domain\Recruitment\Models\ApplicationStageHistory;
use App\Domain\Recruitment\Models\PipelineDefinition;
use App\Domain\Recruitment\Models\PipelineStage;
use App\Domain\Recruitment\Models\StageTransition;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\HttpKernel\Exception\HttpException;

final class SavePipelineDefinition
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function execute(array $data, ?PipelineDefinition $existing = null): PipelineDefinition
    {
        return DB::transaction(function () use ($data, $existing): PipelineDefinition {
            $isDefault = array_key_exists('is_default', $data)
                ? (bool) $data['is_default']
                : ($existing !== null && $existing->is_default);

            if ($isDefault) {
                $resetQuery = PipelineDefinition::query()->where('is_default', true);
                if ($existing !== null) {
                    $resetQuery->where('id', '!=', $existing->id);
                }
                $resetQuery->update(['is_default' => false]);
            }

            if ($existing === null) {
                $name = trim((string) $data['name']);
                $slug = isset($data['slug']) && is_string($data['slug']) && trim($data['slug']) !== ''
                    ? Str::slug(trim($data['slug']))
                    : Str::slug($name).'-'.Str::lower(Str::random(4));

                /** @var PipelineDefinition $definition */
                $definition = PipelineDefinition::query()->create([
                    'name' => $name,
                    'slug' => $slug,
                    'is_default' => $isDefault,
                    'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
                ]);
            } else {
                $updates = ['is_default' => $isDefault];
                if (array_key_exists('name', $data)) {
                    $updates['name'] = trim((string) $data['name']);
                }
                if (array_key_exists('is_active', $data)) {
                    $updates['is_active'] = (bool) $data['is_active'];
                }
                $existing->update($updates);
                $definition = $existing;
            }

            /** @var array<string, PipelineStage> $stageByCode */
            $stageByCode = [];
            /** @var list<string> $keptIds */
            $keptIds = [];

            $stagesInput = $data['stages'] ?? [];
            if (is_array($stagesInput)) {
                $existingStages = $definition->stages()->get()->keyBy('id');
                $existingByCode = $definition->stages()->get()->keyBy('code');

                $position = 1;
                foreach ($stagesInput as $stageInput) {
                    if (! is_array($stageInput)) {
                        continue;
                    }

                    $code = Str::slug(trim((string) $stageInput['code']), '_');
                    if ($code === '') {
                        $code = Str::slug(trim((string) $stageInput['name']), '_');
                    }

                    $stageId = isset($stageInput['id']) && is_string($stageInput['id']) ? $stageInput['id'] : null;
                    $stageModel = ($stageId !== null && $existingStages->has($stageId))
                        ? $existingStages->get($stageId)
                        : $existingByCode->get($code);

                    $attributes = [
                        'name' => trim((string) $stageInput['name']),
                        'code' => $code,
                        'position' => $position++,
                        'is_terminal' => (bool) ($stageInput['is_terminal'] ?? false),
                        'is_rejection' => (bool) ($stageInput['is_rejection'] ?? false),
                        'color' => isset($stageInput['color']) && is_string($stageInput['color']) && trim($stageInput['color']) !== ''
                            ? trim($stageInput['color'])
                            : null,
                    ];

                    if ($stageModel instanceof PipelineStage) {
                        $stageModel->update($attributes);
                    } else {
                        /** @var PipelineStage $stageModel */
                        $stageModel = $definition->stages()->create([
                            'tenant_id' => $definition->tenant_id,
                            ...$attributes,
                        ]);
                    }

                    $stageByCode[$stageModel->code] = $stageModel;
                    $keptIds[] = $stageModel->id;
                }

                $removedStages = $definition->stages()->whereNotIn('id', $keptIds)->get();
                foreach ($removedStages as $removed) {
                    $hasApps = Application::withTrashed()->where('current_stage_id', $removed->id)->exists();
                    $hasHistory = ApplicationStageHistory::query()
                        ->where('from_stage_id', $removed->id)
                        ->orWhere('to_stage_id', $removed->id)
                        ->exists();

                    if ($hasApps || $hasHistory) {
                        throw new HttpException(
                            Response::HTTP_UNPROCESSABLE_ENTITY,
                            "Cannot remove stage [{$removed->name}] because applications or history reference it."
                        );
                    }

                    $removed->delete();
                }
            }

            if (array_key_exists('transitions', $data) && is_array($data['transitions'])) {
                if ($stageByCode === []) {
                    foreach ($definition->stages()->get() as $stage) {
                        $stageByCode[$stage->code] = $stage;
                    }
                }

                $definition->transitions()->delete();

                foreach ($data['transitions'] as $rule) {
                    if (! is_array($rule)) {
                        continue;
                    }

                    $fromCode = trim((string) ($rule['from_stage_code'] ?? ''));
                    $toCode = trim((string) ($rule['to_stage_code'] ?? ''));
                    $fromStage = $stageByCode[$fromCode] ?? null;
                    $toStage = $stageByCode[$toCode] ?? null;

                    if ($fromStage === null || $toStage === null || $fromStage->id === $toStage->id) {
                        continue;
                    }

                    $autoTasks = [];
                    if (isset($rule['auto_tasks']) && is_array($rule['auto_tasks'])) {
                        foreach ($rule['auto_tasks'] as $task) {
                            if (! is_array($task) || trim((string) ($task['title'] ?? '')) === '') {
                                continue;
                            }
                            $autoTasks[] = [
                                'title' => trim((string) $task['title']),
                                'category' => isset($task['category']) && is_string($task['category']) ? trim($task['category']) : null,
                                'due_days' => isset($task['due_days']) ? (int) $task['due_days'] : null,
                                'assigned_role' => isset($task['assigned_role']) && is_string($task['assigned_role']) ? trim($task['assigned_role']) : null,
                            ];
                        }
                    }

                    StageTransition::query()->create([
                        'tenant_id' => $definition->tenant_id,
                        'pipeline_definition_id' => $definition->id,
                        'from_stage_id' => $fromStage->id,
                        'to_stage_id' => $toStage->id,
                        'required_fields' => $this->normalizeStringList($rule['required_fields'] ?? []),
                        'required_documents' => $this->normalizeStringList($rule['required_documents'] ?? []),
                        'require_verified_documents' => (bool) ($rule['require_verified_documents'] ?? false),
                        'allowed_roles' => $this->normalizeStringList($rule['allowed_roles'] ?? []),
                        'auto_tasks' => $autoTasks,
                        'requires_note' => (bool) ($rule['requires_note'] ?? false),
                        'is_active' => array_key_exists('is_active', $rule) ? (bool) $rule['is_active'] : true,
                    ]);
                }
            }

            return $definition->fresh(['stages', 'transitions.fromStage', 'transitions.toStage']) ?? $definition;
        });
    }

    /**
     * @return list<string>
     */
    private function normalizeStringList(mixed $value): array
    {
        if (! is_array($value)) {
            return [];
        }

        $items = [];
        foreach ($value as $entry) {
            if (is_string($entry) && trim($entry) !== '') {
                $items[] = trim($entry);
            }
        }

        return array_values(array_unique($items));
    }
}
