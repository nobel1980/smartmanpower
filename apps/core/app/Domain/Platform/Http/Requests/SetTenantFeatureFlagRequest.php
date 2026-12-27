<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Support\FeatureCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class SetTenantFeatureFlagRequest extends FormRequest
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
            'feature_key' => ['required', 'string', Rule::in(FeatureCatalog::all())],
            'enabled' => ['present', 'nullable', 'boolean'],
            'limit_value' => ['sometimes', 'nullable', 'integer', 'min:0'],
        ];
    }
}
