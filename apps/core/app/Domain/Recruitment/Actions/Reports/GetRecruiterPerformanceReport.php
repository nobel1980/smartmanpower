<?php

namespace App\Domain\Recruitment\Actions\Reports;

use Illuminate\Support\Facades\DB;

final class GetRecruiterPerformanceReport
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     totals: array{
     *         candidates_added: int,
     *         applications_created: int,
     *         transitions_performed: int,
     *         deployments_count: int,
     *         open_tasks_count: int,
     *         completed_tasks_count: int
     *     },
     *     items: list<array{
     *         user_id: string,
     *         user_name: string,
     *         user_email: string,
     *         candidates_added: int,
     *         applications_created: int,
     *         transitions_performed: int,
     *         deployments_count: int,
     *         open_tasks_count: int,
     *         completed_tasks_count: int
     *     }>
     * }
     */
    public function execute(array $filters = []): array
    {
        $query = DB::table('v_report_recruiter_performance');

        if (isset($filters['search']) && is_string($filters['search']) && trim($filters['search']) !== '') {
            $like = '%'.trim($filters['search']).'%';
            $query->where(static function ($builder) use ($like): void {
                $builder->where('user_name', 'ILIKE', $like)
                    ->orWhere('user_email', 'ILIKE', $like);
            });
        }

        $rows = $query
            ->orderByDesc('deployments_count')
            ->orderByDesc('transitions_performed')
            ->orderByDesc('candidates_added')
            ->orderBy('user_name')
            ->get();

        $totals = [
            'candidates_added' => 0,
            'applications_created' => 0,
            'transitions_performed' => 0,
            'deployments_count' => 0,
            'open_tasks_count' => 0,
            'completed_tasks_count' => 0,
        ];
        $items = [];

        foreach ($rows as $row) {
            $entry = [
                'user_id' => (string) $row->user_id,
                'user_name' => (string) $row->user_name,
                'user_email' => (string) $row->user_email,
                'candidates_added' => (int) $row->candidates_added,
                'applications_created' => (int) $row->applications_created,
                'transitions_performed' => (int) $row->transitions_performed,
                'deployments_count' => (int) $row->deployments_count,
                'open_tasks_count' => (int) $row->open_tasks_count,
                'completed_tasks_count' => (int) $row->completed_tasks_count,
            ];

            $totals['candidates_added'] += $entry['candidates_added'];
            $totals['applications_created'] += $entry['applications_created'];
            $totals['transitions_performed'] += $entry['transitions_performed'];
            $totals['deployments_count'] += $entry['deployments_count'];
            $totals['open_tasks_count'] += $entry['open_tasks_count'];
            $totals['completed_tasks_count'] += $entry['completed_tasks_count'];

            $items[] = $entry;
        }

        return [
            'totals' => $totals,
            'items' => $items,
        ];
    }
}
