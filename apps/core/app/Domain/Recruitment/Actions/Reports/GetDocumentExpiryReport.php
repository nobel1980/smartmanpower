<?php

namespace App\Domain\Recruitment\Actions\Reports;

use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class GetDocumentExpiryReport
{
    /**
     * @param  array<string, mixed>  $filters
     * @return array{
     *     summary: array{
     *         expired: int,
     *         expiring_7_days: int,
     *         expiring_30_days: int,
     *         expiring_60_days: int,
     *         valid: int,
     *         no_expiry: int,
     *         total: int
     *     },
     *     by_type: list<array{document_type: string, expired: int, expiring_30_days: int, total: int}>,
     *     items: list<array{
     *         document_id: string,
     *         candidate_id: string,
     *         candidate_code: string,
     *         candidate_name: string,
     *         document_type: string,
     *         verification_status: string,
     *         expires_at: string|null,
     *         days_remaining: int|null,
     *         expiry_bucket: string
     *     }>
     * }
     */
    public function execute(User $actor, array $filters = []): array
    {
        $bucketCounts = DB::table('v_report_document_expiry')
            ->select('expiry_bucket', DB::raw('COUNT(*)::bigint AS total'))
            ->groupBy('expiry_bucket')
            ->pluck('total', 'expiry_bucket');

        $summary = [
            'expired' => (int) ($bucketCounts['expired'] ?? 0),
            'expiring_7_days' => (int) ($bucketCounts['0_7_days'] ?? 0),
            'expiring_30_days' => (int) ($bucketCounts['8_30_days'] ?? 0),
            'expiring_60_days' => (int) ($bucketCounts['31_60_days'] ?? 0),
            'valid' => (int) ($bucketCounts['valid'] ?? 0),
            'no_expiry' => (int) ($bucketCounts['no_expiry'] ?? 0),
            'total' => 0,
        ];
        $summary['total'] = $summary['expired']
            + $summary['expiring_7_days']
            + $summary['expiring_30_days']
            + $summary['expiring_60_days']
            + $summary['valid']
            + $summary['no_expiry'];

        $typeRows = DB::table('v_report_document_expiry')
            ->selectRaw("
                document_type,
                COUNT(*) FILTER (WHERE expiry_bucket = 'expired')::bigint AS expired,
                COUNT(*) FILTER (WHERE expiry_bucket IN ('0_7_days', '8_30_days'))::bigint AS expiring_30_days,
                COUNT(*)::bigint AS total
            ")
            ->groupBy('document_type')
            ->orderBy('document_type')
            ->get();

        $byType = [];
        foreach ($typeRows as $row) {
            $byType[] = [
                'document_type' => (string) $row->document_type,
                'expired' => (int) $row->expired,
                'expiring_30_days' => (int) $row->expiring_30_days,
                'total' => (int) $row->total,
            ];
        }

        // Detail rows respect document sensitivity permissions; roles without documents.view
        // (e.g. Accountant) receive aggregate summaries only.
        $items = [];
        if ($actor->can('documents.view')) {
            $allowedTypes = DocumentTypeCatalog::accessibleTypesFor($actor);
            $detailQuery = DB::table('v_report_document_expiry')
                ->whereIn('document_type', $allowedTypes);

            if (isset($filters['bucket']) && is_string($filters['bucket']) && $filters['bucket'] !== '') {
                $detailQuery->where('expiry_bucket', $filters['bucket']);
            }

            if (isset($filters['document_type']) && is_string($filters['document_type']) && $filters['document_type'] !== '') {
                $detailQuery->where('document_type', $filters['document_type']);
            }

            $detailRows = $detailQuery
                ->orderByRaw('expires_at ASC NULLS LAST')
                ->orderBy('candidate_name')
                ->limit(50)
                ->get();

            foreach ($detailRows as $row) {
                $items[] = [
                    'document_id' => (string) $row->document_id,
                    'candidate_id' => (string) $row->candidate_id,
                    'candidate_code' => (string) $row->candidate_code,
                    'candidate_name' => (string) $row->candidate_name,
                    'document_type' => (string) $row->document_type,
                    'verification_status' => (string) $row->verification_status,
                    'expires_at' => is_string($row->expires_at) ? $row->expires_at : null,
                    'days_remaining' => $row->days_remaining !== null ? (int) $row->days_remaining : null,
                    'expiry_bucket' => (string) $row->expiry_bucket,
                ];
            }
        }

        return [
            'summary' => $summary,
            'by_type' => $byType,
            'items' => $items,
        ];
    }
}
