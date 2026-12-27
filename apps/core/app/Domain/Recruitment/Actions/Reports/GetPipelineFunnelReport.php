<?php

namespace App\Domain\Recruitment\Actions\Reports;

use App\Domain\Recruitment\Models\PipelineDefinition;
use Illuminate\Support\Facades\DB;

final class GetPipelineFunnelReport
{
    /**
     * @return array{
     *     pipelines: list<array{id: string, name: string, is_default: bool}>,
     *     pipeline: array{id: string, name: string, is_default: bool}|null,
     *     stages: list<array{
     *         stage_id: string,
     *         stage_name: string,
     *         stage_code: string,
     *         stage_position: int,
     *         is_terminal: bool,
     *         is_rejection: bool,
     *         color: string|null,
     *         active_applications_count: int,
     *         total_entered_count: int,
     *         avg_days_in_stage: string,
     *         conversion_rate_pct: string
     *     }>
     * }
     */
    public function execute(?string $pipelineDefinitionId = null): array
    {
        $pipelines = PipelineDefinition::query()
            ->orderByDesc('is_default')
            ->orderBy('name')
            ->get(['id', 'name', 'is_default']);

        $pipelineList = array_values($pipelines->map(static fn (PipelineDefinition $p): array => [
            'id' => $p->id,
            'name' => $p->name,
            'is_default' => $p->is_default,
        ])->all());

        $selected = $pipelineDefinitionId !== null && $pipelineDefinitionId !== ''
            ? $pipelines->firstWhere('id', $pipelineDefinitionId)
            : $pipelines->first();

        if ($selected === null) {
            return [
                'pipelines' => $pipelineList,
                'pipeline' => null,
                'stages' => [],
            ];
        }

        $rows = DB::table('v_report_pipeline_funnel')
            ->where('pipeline_definition_id', $selected->id)
            ->orderBy('stage_position')
            ->get();

        $baseline = 0;
        if ($rows->isNotEmpty()) {
            $firstRow = $rows->first();
            $baseline = (int) $firstRow->total_entered_count;
        }

        $stages = [];
        foreach ($rows as $row) {
            $entered = (int) $row->total_entered_count;
            $conversionPct = $baseline > 0
                ? number_format(($entered * 100.0) / $baseline, 2, '.', '')
                : '0.00';

            $stages[] = [
                'stage_id' => (string) $row->stage_id,
                'stage_name' => (string) $row->stage_name,
                'stage_code' => (string) $row->stage_code,
                'stage_position' => (int) $row->stage_position,
                'is_terminal' => (bool) $row->is_terminal,
                'is_rejection' => (bool) $row->is_rejection,
                'color' => is_string($row->color) ? $row->color : null,
                'active_applications_count' => (int) $row->active_applications_count,
                'total_entered_count' => $entered,
                'avg_days_in_stage' => number_format((float) $row->avg_days_in_stage, 2, '.', ''),
                'conversion_rate_pct' => $conversionPct,
            ];
        }

        return [
            'pipelines' => $pipelineList,
            'pipeline' => [
                'id' => $selected->id,
                'name' => $selected->name,
                'is_default' => $selected->is_default,
            ],
            'stages' => $stages,
        ];
    }
}
