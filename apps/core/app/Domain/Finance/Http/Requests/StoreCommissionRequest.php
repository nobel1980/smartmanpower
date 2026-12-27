<?php

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreCommissionRequest extends FormRequest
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
            'candidate_id' => ['required', 'uuid'],
            'application_id' => ['nullable', 'uuid'],
            'commission_rule_id' => ['nullable', 'uuid'],
            'stage_code' => ['nullable', 'string', 'max:64'],
            'entry_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'base_amount' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
