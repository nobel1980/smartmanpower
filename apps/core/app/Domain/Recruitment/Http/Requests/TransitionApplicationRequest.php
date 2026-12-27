<?php

namespace App\Domain\Recruitment\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

final class TransitionApplicationRequest extends FormRequest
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
            'to_stage_id' => ['required', 'uuid'],
            'note' => ['nullable', 'string', 'max:2000'],
        ];
    }
}
