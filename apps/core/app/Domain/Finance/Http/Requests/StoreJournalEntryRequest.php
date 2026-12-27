<?php

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreJournalEntryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'description' => ['required', 'string', 'max:500'],
            'entry_no' => ['nullable', 'string', 'max:40'],
            'reference_type' => ['nullable', 'string', 'max:80'],
            'reference_id' => ['nullable', 'uuid'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'uuid'],
            'lines.*.currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'lines.*.debit' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.credit' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'lines.*.memo' => ['nullable', 'string', 'max:255'],
        ];
    }
}
