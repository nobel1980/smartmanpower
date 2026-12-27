<?php

namespace App\Domain\Finance\Policies;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Models\User;

final class FinancePolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('finance.view');
    }

    public function view(mixed $user, Account|JournalEntry|FiscalPeriod $model): bool
    {
        return $user instanceof User
            && $user->tenant_id === $model->tenant_id
            && $user->can('finance.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('finance.manage');
    }

    public function update(mixed $user, Account|FiscalPeriod $model): bool
    {
        return $user instanceof User
            && $user->tenant_id === $model->tenant_id
            && $user->can('finance.manage');
    }

    public function reverse(mixed $user, JournalEntry $entry): bool
    {
        return $user instanceof User
            && $user->tenant_id === $entry->tenant_id
            && $user->can('finance.manage');
    }

    public function lock(mixed $user, FiscalPeriod $period): bool
    {
        return $user instanceof User
            && $user->tenant_id === $period->tenant_id
            && $user->can('finance.manage');
    }

    public function unlock(mixed $user, FiscalPeriod $period): bool
    {
        return $user instanceof User
            && $user->tenant_id === $period->tenant_id
            && $user->can('finance.manage');
    }
}
