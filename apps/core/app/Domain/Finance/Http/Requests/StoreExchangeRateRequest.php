<?php

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreExchangeRateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'base_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'quote_currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/', 'different:base_currency'],
            'rate' => ['required', 'regex:/^\d+(\.\d{1,8})?$/'],
            'effective_date' => ['required', 'date_format:Y-m-d'],
            'source' => ['nullable', 'string', 'max:64'],
        ];
    }
}
