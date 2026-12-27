<?php

namespace App\Domain\Finance\Policies;

use App\Domain\Finance\Models\Account;
use App\Domain\Finance\Models\CandidateReceivable;
use App\Domain\Finance\Models\CandidateRefund;
use App\Domain\Finance\Models\Commission;
use App\Domain\Finance\Models\CommissionPayout;
use App\Domain\Finance\Models\CommissionRule;
use App\Domain\Finance\Models\ExchangeRate;
use App\Domain\Finance\Models\FiscalPeriod;
use App\Domain\Finance\Models\JournalEntry;
use App\Models\User;

final class FinancePolicy
{
    public function viewAny(mixed $user): bool
    {
        return $user instanceof User && $user->can('finance.view');
    }

    public function view(
        mixed $user,
        Account|JournalEntry|FiscalPeriod|ExchangeRate|CandidateReceivable|CandidateRefund|CommissionRule|Commission|CommissionPayout $model,
    ): bool {
        return $user instanceof User
            && $user->tenant_id === $model->tenant_id
            && $user->can('finance.view');
    }

    public function create(mixed $user): bool
    {
        return $user instanceof User && $user->can('finance.manage');
    }

    public function update(mixed $user, Account|FiscalPeriod|CommissionRule $model): bool
    {
        return $user instanceof User
            && $user->tenant_id === $model->tenant_id
            && $user->can('finance.manage');
    }

    public function reverse(mixed $user, JournalEntry|Commission $model): bool
    {
        return $user instanceof User
            && $user->tenant_id === $model->tenant_id
            && $user->can('finance.manage');
    }

    public function approve(mixed $user, CandidateRefund $refund): bool
    {
        return $user instanceof User
            && $user->tenant_id === $refund->tenant_id
            && $user->can('finance.manage');
    }

    public function pay(mixed $user, CandidateRefund $refund): bool
    {
        return $user instanceof User
            && $user->tenant_id === $refund->tenant_id
            && $user->can('finance.manage');
    }

    public function recognize(mixed $user, CandidateReceivable $receivable): bool
    {
        return $user instanceof User
            && $user->tenant_id === $receivable->tenant_id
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
