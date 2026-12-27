<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Support\AccountCatalog;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use App\Support\Tenancy\TenantContext;
use Illuminate\Validation\ValidationException;
use RuntimeException;

final class CreateAccount
{
    public function __construct(
        private readonly TenantContext $tenantContext,
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     code: string,
     *     name: string,
     *     type: string,
     *     normal_balance?: string|null,
     *     parent_id?: string|null,
     *     currency?: string|null,
     *     is_active?: bool,
     *     description?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(array $data, ?User $actor = null): Account
    {
        $tenantId = $this->tenantContext->id();

        if ($tenantId === null) {
            throw new RuntimeException('CreateAccount requires an active tenant context.');
        }

        $code = strtoupper(trim($data['code']));

        if (Account::query()->where('tenant_id', $tenantId)->where('code', $code)->exists()) {
            throw ValidationException::withMessages([
                'code' => ["Account code {$code} already exists."],
            ]);
        }

        $parentId = isset($data['parent_id']) && $data['parent_id'] !== '' ? $data['parent_id'] : null;

        if ($parentId !== null) {
            $parentExists = Account::query()
                ->where('tenant_id', $tenantId)
                ->where('id', $parentId)
                ->exists();

            if (! $parentExists) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Parent account was not found for this agency.'],
                ]);
            }
        }

        $type = $data['type'];
        $expectedNormal = AccountCatalog::normalBalanceFor($type);
        $normalBalance = isset($data['normal_balance']) && $data['normal_balance'] !== ''
            ? $data['normal_balance']
            : $expectedNormal;

        $currency = isset($data['currency']) && trim($data['currency']) !== ''
            ? strtoupper(trim($data['currency']))
            : null;

        /** @var Account $account */
        $account = Account::query()->create([
            'tenant_id' => $tenantId,
            'code' => $code,
            'name' => trim($data['name']),
            'type' => $type,
            'normal_balance' => $normalBalance,
            'parent_id' => $parentId,
            'currency' => $currency,
            'is_system' => false,
            'is_active' => $data['is_active'] ?? true,
            'description' => isset($data['description']) ? trim($data['description']) : null,
        ]);

        $this->auditLogger->record(
            'account_created',
            $account,
            null,
            [
                'code' => $account->code,
                'name' => $account->name,
                'type' => $account->type,
                'normal_balance' => $account->normal_balance,
                'currency' => $account->currency,
            ],
            $actor
        );

        return $account;
    }
}
