<?php

namespace App\Support\Audit;

/**
 * Recursively redacts sensitive credentials and PII keys before persisting audit diffs.
 */
final class AuditRedactor
{
    public const REDACTED = '[REDACTED]';

    /** @var list<string> */
    private const EXACT_KEYS = [
        'password',
        'password_confirmation',
        'remember_token',
        'token',
        'secret',
        'two_factor_secret',
        'two_factor_recovery_codes',
        'nid',
        'national_id',
        'passport_no',
        'passport_number',
        'document_number',
        'reference_no',
        'authorization',
        'api_key',
        'private_key',
    ];

    /** @var list<string> */
    private const SUFFIXES = [
        '_encrypted',
        '_bidx',
        '_secret',
        '_token',
    ];

    /** @var list<string> */
    private const SUBSTRINGS = [
        'password',
        'secret',
        'token',
        'two_factor',
        'passport',
        'national_id',
        'medical',
        'gamca',
        'authorization',
        'api_key',
        'private_key',
    ];

    /**
     * @param  array<array-key, mixed>|null  $payload
     * @param  list<string>  $extraKeys
     * @return array<array-key, mixed>|null
     */
    public function redact(?array $payload, array $extraKeys = []): ?array
    {
        if ($payload === null) {
            return null;
        }

        $normalizedExtra = array_map('strtolower', $extraKeys);

        return $this->walk($payload, $normalizedExtra);
    }

    /**
     * @param  array<array-key, mixed>  $data
     * @param  list<string>  $extraKeys
     * @return array<array-key, mixed>
     */
    private function walk(array $data, array $extraKeys): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            if (is_string($key) && $this->shouldRedactKey($key, $extraKeys)) {
                $result[$key] = $value === null ? null : self::REDACTED;

                continue;
            }

            if (is_array($value)) {
                $result[$key] = $this->walk($value, $extraKeys);

                continue;
            }

            $result[$key] = $value;
        }

        return $result;
    }

    /**
     * @param  list<string>  $extraKeys
     */
    private function shouldRedactKey(string $key, array $extraKeys): bool
    {
        $lower = strtolower($key);

        if (in_array($lower, self::EXACT_KEYS, true) || in_array($lower, $extraKeys, true)) {
            return true;
        }

        foreach (self::SUFFIXES as $suffix) {
            if (str_ends_with($lower, $suffix)) {
                return true;
            }
        }

        foreach (self::SUBSTRINGS as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }
}
