<?php

namespace App\Domain\Finance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class StoreCandidateReceivableRequest extends FormRequest
{
    public function authorize(): bool
    {
        return (bool) $this->user()?->can('finance.manage');
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'receivable_code' => ['nullable', 'string', 'max:40'],
            'candidate_id' => ['required', 'uuid'],
            'application_id' => ['nullable', 'uuid'],
            'issue_date' => ['required', 'date_format:Y-m-d'],
            'currency' => ['required', 'string', 'size:3', 'regex:/^[A-Za-z]{3}$/'],
            'total_amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'notes' => ['nullable', 'string', 'max:1000'],
            'installments' => ['required', 'array', 'min:1'],
            'installments.*.label' => ['required', 'string', 'max:120'],
            'installments.*.due_date' => ['required', 'date_format:Y-m-d'],
            'installments.*.amount' => ['required', 'regex:/^\d+(\.\d{1,4})?$/'],
            'installments.*.stage_code' => ['nullable', 'string', 'max:64'],
        ];
    }
}
