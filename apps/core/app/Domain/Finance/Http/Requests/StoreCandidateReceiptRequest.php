<?php

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Models\CandidateReceipt;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCandidateReceiptRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receipt_no' => ['nullable', 'string', 'max:40'],
            'payment_schedule_item_id' => ['nullable', 'uuid'],
            'receipt_date' => ['required', 'date_format:Y-m-d'],
            'paid_amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'paid_currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'exchange_rate_id' => ['nullable', 'uuid'],
            'payment_method' => ['required', 'string', Rule::in(CandidateReceipt::PAYMENT_METHODS)],
            'deposit_account_id' => ['required', 'uuid'],
            'reference_no' => ['nullable', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
