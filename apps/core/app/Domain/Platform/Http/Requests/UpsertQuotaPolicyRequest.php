<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Support\UsageMeterCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpsertQuotaPolicyRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'meter_key' => ['required', 'string', Rule::in(UsageMeterCatalog::all())],
            'monthly_limit' => ['nullable', 'integer', 'min:0'],
            'hard_cap' => ['sometimes', 'boolean'],
            'overage_unit_price' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'warn_threshold_pct' => ['sometimes', 'integer', 'min:1', 'max:100'],
        ];
    }
}
