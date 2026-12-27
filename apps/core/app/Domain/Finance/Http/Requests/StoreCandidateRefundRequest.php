<?php

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Models\CandidateRefund;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCandidateRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'candidate_receivable_id' => ['required', 'uuid'],
            'processing_task_id' => ['nullable', 'uuid'],
            'refund_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'reason_type' => ['required', 'string', Rule::in(CandidateRefund::REASON_TYPES)],
            'reason' => ['required', 'string', 'max:500'],
            'payout_account_id' => ['required', 'uuid'],
        ];
    }
}
