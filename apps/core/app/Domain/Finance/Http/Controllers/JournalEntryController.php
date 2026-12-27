<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Http\Requests\ListJournalEntriesRequest;
use App\Domain\Finance\Http\Requests\ReverseJournalEntryRequest;
use App\Domain\Finance\Http\Requests\StoreJournalEntryRequest;
use App\Domain\Finance\Http\Resources\JournalEntryResource;
use App\Domain\Finance\Models\JournalEntry;
use App\Domain\Finance\Services\LedgerService;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class JournalEntryController extends Controller
{
    public function index(ListJournalEntriesRequest $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', JournalEntry::class);

        $filters = $request->validated();

        $query = JournalEntry::query()
            ->with(['lines.account', 'reversedByEntry', 'postedBy'])
            ->orderByDesc('entry_date')
            ->orderByDesc('posted_at');

        if (isset($filters['from_date']) && is_string($filters['from_date']) && $filters['from_date'] !== '') {
            $query->whereDate('entry_date', '>=', $filters['from_date']);
        }

        if (isset($filters['to_date']) && is_string($filters['to_date']) && $filters['to_date'] !== '') {
            $query->whereDate('entry_date', '<=', $filters['to_date']);
        }

        if (isset($filters['currency']) && is_string($filters['currency']) && $filters['currency'] !== '') {
            $currency = strtoupper($filters['currency']);
            $query->whereHas('lines', fn ($q) => $q->where('currency', $currency));
        }

        if (isset($filters['account_id']) && is_string($filters['account_id']) && $filters['account_id'] !== '') {
            $accountId = $filters['account_id'];
            $query->whereHas('lines', fn ($q) => $q->where('account_id', $accountId));
        }

        if (isset($filters['q']) && is_string($filters['q']) && trim($filters['q']) !== '') {
            $term = '%'.strtolower(trim($filters['q'])).'%';
            $query->where(function ($q) use ($term): void {
                $q->whereRaw('LOWER(entry_no) LIKE ?', [$term])
                    ->orWhereRaw('LOWER(description) LIKE ?', [$term]);
            });
        }

        $perPage = isset($filters['per_page']) ? (int) $filters['per_page'] : 20;

        return JournalEntryResource::collection($query->paginate($perPage));
    }

    public function store(StoreJournalEntryRequest $request, LedgerService $ledgerService): JsonResponse
    {
        Gate::authorize('create', JournalEntry::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{entry_date: string, description: string, entry_no?: string|null, reference_type?: string|null, reference_id?: string|null, idempotency_key?: string|null, lines: list<array{account_id: string, currency: string, debit?: string|int|null, credit?: string|int|null, memo?: string|null}>} $data */
        $data = $request->validated();

        $entry = $ledgerService->post($data, $actor);

        return (new JournalEntryResource($entry))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(JournalEntry $journalEntry): JournalEntryResource
    {
        Gate::authorize('view', $journalEntry);

        return new JournalEntryResource(
            $journalEntry->load(['lines.account', 'reversesEntry', 'reversedByEntry', 'postedBy'])
        );
    }

    public function reverse(
        ReverseJournalEntryRequest $request,
        JournalEntry $journalEntry,
        LedgerService $ledgerService,
    ): JsonResponse {
        Gate::authorize('reverse', $journalEntry);

        /** @var User $actor */
        $actor = $request->user();
        $entryDate = (string) $request->validated('entry_date');
        $reason = (string) $request->validated('reason');

        $reversal = $ledgerService->reverse($journalEntry, $entryDate, $reason, $actor);

        return (new JournalEntryResource($reversal))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }
}
