<?php

namespace App\Domain\Finance\Http\Requests;

use App\Domain\Finance\Support\AccountCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class StoreAccountRequest extends FormRequest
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
            'code' => ['required', 'string', 'max:32', 'regex:/^[A-Za-z0-9._-]+$/'],
            'name' => ['required', 'string', 'max:255'],
            'type' => ['required', 'string', Rule::in(AccountCatalog::TYPES)],
            'normal_balance' => ['nullable', 'string', Rule::in(AccountCatalog::NORMAL_BALANCES)],
            'parent_id' => ['nullable', 'uuid'],
            'currency' => ['nullable', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'is_active' => ['sometimes', 'boolean'],
            'description' => ['nullable', 'string', 'max:1000'],
        ];
    }
}
