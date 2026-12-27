<?php

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateCommissionRuleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'string', 'max:120'],
            'priority' => ['sometimes', 'integer', 'min:1', 'max:9999'],
            'is_active' => ['sometimes', 'boolean'],
            'trigger_stage_code' => ['nullable', 'string', 'max:64'],
        ];
    }
}
