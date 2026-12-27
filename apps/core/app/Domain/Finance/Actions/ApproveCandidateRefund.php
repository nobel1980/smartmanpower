<?php

namespace App\Domain\Finance\Actions;

use App\Domain\Finance\Models\CandidateRefund;
use App\Models\User;
use App\Support\Audit\AuditLogger;
use Illuminate\Validation\ValidationException;

final class ApproveCandidateRefund
{
    public function __construct(
        private readonly AuditLogger $auditLogger,
    ) {}

    /**
     * @throws ValidationException
     */
    public function execute(CandidateRefund $refund, User $actor): CandidateRefund
    {
        if ($refund->status !== CandidateRefund::STATUS_PENDING) {
            throw ValidationException::withMessages([
                'refund' => ["Only pending refunds can be approved (current status: {$refund->status})."],
            ]);
        }

        $refund->update([
            'status' => CandidateRefund::STATUS_APPROVED,
            'approved_by' => $actor->id,
            'approved_at' => now(),
        ]);

        $this->auditLogger->record(
            'candidate_refund_approved',
            $refund,
            ['status' => CandidateRefund::STATUS_PENDING],
            ['status' => CandidateRefund::STATUS_APPROVED, 'refund_no' => $refund->refund_no],
            $actor
        );

        return $refund->load(['receivable.candidate', 'payoutAccount', 'approver']);
    }
}
