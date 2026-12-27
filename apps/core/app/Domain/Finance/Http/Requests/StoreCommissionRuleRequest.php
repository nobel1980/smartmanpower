<?php

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Models\CommissionRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreCommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'sub_agent_id' => ['nullable', 'uuid'],
            'demand_id' => ['nullable', 'uuid'],
            'calculation_type' => ['required', 'string', Rule::in(CommissionRule::CALCULATION_TYPES)],
            'fixed_amount' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'percent_rate' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'trigger_stage_code' => ['nullable', 'string', 'max:64'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
        ];
    }
}
