<?php

namespace App\Domain\Platform\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class GeneratePlatformInvoiceRequest extends FormRequest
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
            'period_month' => ['required', 'regex:/^\d{4}-\d{2}$/'],
            'tax_amount' => ['nullable', 'regex:/^\d+(\.\d{1,4})?$/'],
            'due_days' => ['sometimes', 'integer', 'min:1', 'max:180'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
