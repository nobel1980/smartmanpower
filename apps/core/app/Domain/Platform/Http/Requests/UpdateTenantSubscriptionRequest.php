<?php

namespace App\Domain\Platform\Http\Requests;

use App\Domain\Platform\Models\Subscription;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class UpdateTenantSubscriptionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'plan_code' => ['required', 'string', 'max:64', 'exists:plans,code'],
            'status' => ['required', 'string', Rule::in([
                Subscription::STATUS_ACTIVE,
                Subscription::STATUS_TRIALING,
                Subscription::STATUS_PAST_DUE,
                Subscription::STATUS_CANCELED,
            ])],
            'ends_at' => ['nullable', 'date'],
        ];
    }
}
