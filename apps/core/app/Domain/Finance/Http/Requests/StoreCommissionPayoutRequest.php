<?php

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Models\CandidateReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCommissionPayoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'sub_agent_id' => ['required', 'uuid'],
            'payout_date' => ['required', 'date_format:Y-m-d'],
            'payout_account_id' => ['required', 'uuid'],
            'payment_method' => ['required', 'string', Rule::in(CandidateReceipt::PAYMENT_METHODS)],
            'paid_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'exchange_rate_id' => ['nullable', 'uuid'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'items' => ['required', 'array', 'min:1'],
            'items.*.commission_id' => ['required', 'uuid'],
            'items.*.amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
        ];
    }
}
