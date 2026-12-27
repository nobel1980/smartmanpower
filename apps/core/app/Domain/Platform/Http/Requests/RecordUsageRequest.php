<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Support\UsageMeterCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class RecordUsageRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'tenant_id' => ['required', 'uuid', 'exists:tenants,id'],
            'meter_key' => ['required', 'string', Rule::in(UsageMeterCatalog::all())],
            'units' => ['required', 'integer', 'min:1', 'max:1000000'],
            'period_month' => ['nullable', 'regex:/^\d{4}-\d{2}$/'],
            'idempotency_key' => ['nullable', 'string', 'max:120'],
            'metadata' => ['nullable', 'array'],
        ];
    }
}
