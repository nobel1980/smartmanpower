<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\Account;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

final class UpdateAccount
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @param  array{
     *     code?: string,
     *     name?: string,
     *     type?: string,
     *     normal_balance?: string,
     *     parent_id?: string|null,
     *     currency?: string|null,
     *     is_active?: bool,
     *     description?: string|null
     * }  $data
     *
     * @throws ValidationException
     */
    public function execute(Account $account, array $data, ?User $actor = null): Account
    {
        if ($account->is_system) {
            if (array_key_exists('code', $data) && strtoupper(trim($data['code'])) !== $account->code) {
                throw ValidationException::withMessages([
                    'code' => ['System account codes cannot be changed.'],
                ]);
            }

            if (array_key_exists('type', $data) && $data['type'] !== $account->type) {
                throw ValidationException::withMessages([
                    'type' => ['System account types cannot be changed.'],
                ]);
            }
        }

        $updates = [];

        if (array_key_exists('code', $data) && ! $account->is_system) {
            $newCode = strtoupper(trim($data['code']));
            $duplicate = Account::query()
                ->where('tenant_id', $account->tenant_id)
                ->where('code', $newCode)
                ->where('id', '!=', $account->id)
                ->exists();

            if ($duplicate) {
                throw ValidationException::withMessages([
                    'code' => ["Account code {$newCode} already exists."],
                ]);
            }

            $updates['code'] = $newCode;
        }

        if (array_key_exists('name', $data)) {
            $updates['name'] = trim($data['name']);
        }

        if (array_key_exists('type', $data) && ! $account->is_system) {
            $updates['type'] = $data['type'];
        }

        if (array_key_exists('normal_balance', $data) && ! $account->is_system) {
            $updates['normal_balance'] = $data['normal_balance'];
        }

        if (array_key_exists('parent_id', $data)) {
            $parentId = $data['parent_id'] !== null && $data['parent_id'] !== '' ? $data['parent_id'] : null;

            if ($parentId !== null) {
                if ($parentId === $account->id) {
                    throw ValidationException::withMessages([
                        'parent_id' => ['An account cannot be its own parent.'],
                    ]);
                }

                $this->assertNoCycle($account, $parentId);
            }

            $updates['parent_id'] = $parentId;
        }

        if (array_key_exists('currency', $data) && ! $account->is_system) {
            $updates['currency'] = $data['currency'] !== null && trim($data['currency']) !== ''
                ? strtoupper(trim($data['currency']))
                : null;
        }

        if (array_key_exists('is_active', $data)) {
            $updates['is_active'] = $data['is_active'];
        }

        if (array_key_exists('description', $data)) {
            $updates['description'] = $data['description'] !== null ? trim($data['description']) : null;
        }

        $before = $account->only(['code', 'name', 'type', 'normal_balance', 'parent_id', 'currency', 'is_active', 'description']);

        if ($updates !== []) {
            $account->fill($updates);
            $account->save();

            $this->auditLogger->record(
                'account_updated',
                $account,
                $before,
                $account->only(['code', 'name', 'type', 'normal_balance', 'parent_id', 'currency', 'is_active', 'description']),
                $actor
            );
        }

        return $account;
    }

    /**
     * @throws ValidationException
     */
    private function assertNoCycle(Account $account, string $proposedParentId): void
    {
        $cursorId = $proposedParentId;
        $visited = [$account->id => true];

        while ($cursorId !== null) {
            if (isset($visited[$cursorId])) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Selecting this parent account would create a hierarchy cycle.'],
                ]);
            }

            $visited[$cursorId] = true;

            /** @var Account|null $parent */
            $parent = Account::query()
                ->where('tenant_id', $account->tenant_id)
                ->where('id', $cursorId)
                ->first();

            if ($parent === null) {
                throw ValidationException::withMessages([
                    'parent_id' => ['Parent account was not found for this agency.'],
                ]);
            }

            $cursorId = $parent->parent_id;
        }
    }
}
