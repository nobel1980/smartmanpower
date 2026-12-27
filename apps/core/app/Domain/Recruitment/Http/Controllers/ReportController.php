<?php

namespace App\Domain\Recruitment\Http\Controllers;

use App\Domain\Recruitment\Actions\Reports\GetDemandFillRateReport;
use App\Domain\Recruitment\Actions\Reports\GetDocumentExpiryReport;
use App\Domain\Recruitment\Actions\Reports\GetPipelineFunnelReport;
use App\Domain\Recruitment\Actions\Reports\GetRecruiterPerformanceReport;
use App\Domain\Recruitment\Http\Requests\Reports\DemandFillRateReportRequest;
use App\Domain\Recruitment\Http\Requests\Reports\DocumentExpiryReportRequest;
use App\Domain\Recruitment\Http\Requests\Reports\PipelineFunnelReportRequest;
use App\Domain\Recruitment\Http\Requests\Reports\RecruiterPerformanceReportRequest;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReportController extends Controller
{
    public function pipelineFunnel(
        PipelineFunnelReportRequest $request,
        GetPipelineFunnelReport $report,
    ): JsonResponse {
        $this->authorizeReports($request);

        $pipelineId = $request->validated('pipeline_definition_id');

        return response()->json([
            'data' => $report->execute(is_string($pipelineId) ? $pipelineId : null),
        ]);
    }

    public function demandFillRate(
        DemandFillRateReportRequest $request,
        GetDemandFillRateReport $report,
    ): JsonResponse {
        $this->authorizeReports($request);

        return response()->json([
            'data' => $report->execute($request->validated()),
        ]);
    }

    public function documentExpiry(
        DocumentExpiryReportRequest $request,
        GetDocumentExpiryReport $report,
    ): JsonResponse {
        $actor = $this->authorizeReports($request);

        return response()->json([
            'data' => $report->execute($actor, $request->validated()),
        ]);
    }

    public function recruiterPerformance(
        RecruiterPerformanceReportRequest $request,
        GetRecruiterPerformanceReport $report,
    ): JsonResponse {
        $this->authorizeReports($request);

        return response()->json([
            'data' => $report->execute($request->validated()),
        ]);
    }

    private function authorizeReports(Request $request): User
    {
        $user = $request->user();

        if (! $user instanceof User || ! $user->can('reports.view')) {
            abort(Response::HTTP_FORBIDDEN, 'You do not have permission to view reports.');
        }

        return $user;
    }
}
