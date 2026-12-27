<?php

namespace App\Domain\Recruitment\Http\Requests\Reports;

use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

final class DocumentExpiryReportRequest extends FormRequest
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
            'bucket' => ['nullable', 'string', Rule::in([
                'expired',
                '0_7_days',
                '8_30_days',
                '31_60_days',
                'valid',
                'no_expiry',
            ])],
            'document_type' => ['nullable', 'string', Rule::in(DocumentTypeCatalog::all())],
        ];
    }
}
