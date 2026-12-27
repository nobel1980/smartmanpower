<?php

namespace App\Domain\Recruitment\Support;

use App\Domain\Recruitment\Models\Candidate;

/**
 * Supported candidate fields that pipeline stage transitions can require.
 */
final class PipelineRuleCatalog
{
    /** @var list<string> */
    public const CANDIDATE_FIELDS = [
        'passport_no',
        'passport_expiry_date',
        'national_id',
        'date_of_birth',
        'phone',
        'email',
        'district',
        'primary_trade',
        'gender',
        'education_level',
    ];

    public static function candidateHasField(Candidate $candidate, string $field): bool
    {
        $value = match ($field) {
            'passport_no' => $candidate->passport_no_encrypted,
            'national_id' => $candidate->national_id_encrypted,
            default => $candidate->getAttribute($field),
        };

        if ($value === null) {
            return false;
        }

        if (is_string($value)) {
            return trim($value) !== '';
        }

        return true;
    }
}
