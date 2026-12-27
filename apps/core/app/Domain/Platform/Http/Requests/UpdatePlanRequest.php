<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Support\FeatureCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdatePlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'description' => ['sometimes', 'nullable', 'string'],
            'monthly_price' => ['sometimes', 'required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'currency' => ['sometimes', 'required', 'string', 'size:3'],
            'is_active' => ['sometimes', 'boolean'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'features' => ['sometimes', 'array'],
            'features.*.feature_key' => ['required', 'string', Rule::in(FeatureCatalog::all())],
            'features.*.enabled' => ['required', 'boolean'],
            'features.*.limit_value' => ['nullable', 'integer', 'min:0'],
            'features.*.config' => ['sometimes', 'array'],
        ];
    }
}
