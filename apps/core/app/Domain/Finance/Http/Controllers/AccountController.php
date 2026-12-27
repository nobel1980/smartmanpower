<?php

namespace App\Domain\Finance\Http\Controllers;

use App\Domain\Finance\Actions\CreateAccount;
use App\Domain\Finance\Actions\UpdateAccount;
use App\Domain\Finance\Http\Requests\StoreAccountRequest;
use App\Domain\Finance\Http\Requests\UpdateAccountRequest;
use App\Domain\Finance\Http\Resources\AccountResource;
use App\Domain\Finance\Models\Account;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;

final class AccountController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        Gate::authorize('viewAny', Account::class);

        $query = Account::query()->orderBy('code');

        if ($request->filled('type')) {
            $query->where('type', (string) $request->string('type'));
        }

        if ($request->has('is_active')) {
            $query->where('is_active', $request->boolean('is_active'));
        }

        return AccountResource::collection($query->get());
    }

    public function store(StoreAccountRequest $request, CreateAccount $createAccount): JsonResponse
    {
        Gate::authorize('create', Account::class);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{code: string, name: string, type: string, normal_balance?: string|null, parent_id?: string|null, currency?: string|null, is_active?: bool, description?: string|null} $data */
        $data = $request->validated();

        $account = $createAccount->execute($data, $actor);

        return (new AccountResource($account))
            ->response()
            ->setStatusCode(Response::HTTP_CREATED);
    }

    public function show(Account $account): AccountResource
    {
        Gate::authorize('view', $account);

        return new AccountResource($account);
    }

    public function update(
        UpdateAccountRequest $request,
        Account $account,
        UpdateAccount $updateAccount,
    ): AccountResource {
        Gate::authorize('update', $account);

        /** @var User $actor */
        $actor = $request->user();
        /** @var array{code?: string, name?: string, type?: string, normal_balance?: string, parent_id?: string|null, currency?: string|null, is_active?: bool, description?: string|null} $data */
        $data = $request->validated();

        return new AccountResource($updateAccount->execute($account, $data, $actor));
    }
}
