<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\GetAccountStatement;
use App\Domain\Finance\Actions\GetTrialBalance;
use App\Domain\Finance\Http\Requests\AccountStatementRequest;
use App\Domain\Finance\Http\Requests\TrialBalanceRequest;
use App\Domain\Finance\Models\Account;
use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

final class LedgerReportController extends Controller
{
    public function trialBalance(TrialBalanceRequest $request, GetTrialBalance $getTrialBalance): JsonResponse
    {
        Gate::authorize('viewAny', Account::class);

        $fromDateRaw = $request->validated('from_date');
        $asOfDateRaw = $request->validated('as_of_date');
        $currencyRaw = $request->validated('currency');

        $data = $getTrialBalance->execute(
            is_string($fromDateRaw) ? $fromDateRaw : null,
            is_string($asOfDateRaw) ? $asOfDateRaw : null,
            is_string($currencyRaw) ? $currencyRaw : null,
        );

        return response()->json(['data' => $data]);
    }

    public function accountStatement(
        AccountStatementRequest $request,
        Account $account,
        GetAccountStatement $getStatement,
    ): JsonResponse {
        Gate::authorize('view', $account);

        $fromDateRaw = $request->validated('from_date');
        $toDateRaw = $request->validated('to_date');
        $currencyRaw = $request->validated('currency');

        $data = $getStatement->execute(
            $account,
            is_string($fromDateRaw) ? $fromDateRaw : null,
            is_string($toDateRaw) ? $toDateRaw : null,
            is_string($currencyRaw) ? $currencyRaw : null,
        );

        return response()->json(['data' => $data]);
    }
}
