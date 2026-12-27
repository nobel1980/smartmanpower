<?php

namespace App\Domain\Recruitment\Actions\Reports;

use Illuminate\Support\Facades\DB;

final class GetDemandFillRateReport
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     summary: array{
     *         demands_count: int,
     *         total_quantity: int,
     *         filled_quantity: int,
     *         overall_fill_rate_pct: string,
     *         active_applications_count: int
     *     },
     *     items: list<array{
     *         demand_id: string,
     *         demand_code: string,
     *         demand_title: string,
     *         employer_id: string,
     *         employer_name: string,
     *         destination_country: string,
     *         status: string,
     *         deadline: string|null,
     *         positions_count: int,
     *         total_quantity: int,
     *         filled_quantity: int,
     *         active_applications_count: int,
     *         fill_rate_pct: string
     *     }>
     * }
     */
    public function execute(array $filters = []): array
    {
        $query = DB::table('v_report_demand_fill_rate');

        if (isset($filters['status']) && is_string($filters['status']) && $filters['status'] !== '') {
            $query->where('status', $filters['status']);
        }

        if (isset($filters['destination_country']) && is_string($filters['destination_country']) && trim($filters['destination_country']) !== '') {
            $query->where('destination_country', trim($filters['destination_country']));
        }

        if (isset($filters['employer_id']) && is_string($filters['employer_id']) && $filters['employer_id'] !== '') {
            $query->where('employer_id', $filters['employer_id']);
        }

        $rows = $query
            ->orderByDesc('fill_rate_pct')
            ->orderBy('demand_title')
            ->get();

        $totalQty = 0;
        $filledQty = 0;
        $activeApps = 0;
        $items = [];

        foreach ($rows as $row) {
            $qty = (int) $row->total_quantity;
            $filled = (int) $row->filled_quantity;
            $apps = (int) $row->active_applications_count;

            $totalQty += $qty;
            $filledQty += $filled;
            $activeApps += $apps;

            $items[] = [
                'demand_id' => (string) $row->demand_id,
                'demand_code' => (string) $row->demand_code,
                'demand_title' => (string) $row->demand_title,
                'employer_id' => (string) $row->employer_id,
                'employer_name' => (string) $row->employer_name,
                'destination_country' => (string) $row->destination_country,
                'status' => (string) $row->status,
                'deadline' => is_string($row->deadline) ? $row->deadline : null,
                'positions_count' => (int) $row->positions_count,
                'total_quantity' => $qty,
                'filled_quantity' => $filled,
                'active_applications_count' => $apps,
                'fill_rate_pct' => number_format((float) $row->fill_rate_pct, 2, '.', ''),
            ];
        }

        $overallPct = $totalQty > 0
            ? number_format(($filledQty * 100.0) / $totalQty, 2, '.', '')
            : '0.00';

        return [
            'summary' => [
                'demands_count' => count($items),
                'total_quantity' => $totalQty,
                'filled_quantity' => $filledQty,
                'overall_fill_rate_pct' => $overallPct,
                'active_applications_count' => $activeApps,
            ],
            'items' => $items,
        ];
    }
}
