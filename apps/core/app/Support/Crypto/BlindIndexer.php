<?php

namespace App\Support\Crypto;

use RuntimeException;

/**
 * Deterministic tenant-scoped HMAC-SHA256 blind indexing and normalizers
 * for exact-match lookup on encrypted PII fields (passport number, national ID, phone).
 */
final class BlindIndexer
{
    public function normalizePassport(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    public function normalizeNationalId(string $value): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $value));
    }

    public function normalizePhone(string $value): string
    {
        $stripped = (string) preg_replace('/[^0-9+]/', '', trim($value));

        if ($stripped === '') {
            return '';
        }

        // Normalize Bangladesh mobile numbers (01XXXXXXXXX or 8801XXXXXXXXX -> +8801XXXXXXXXX).
        if (preg_match('/^01[3-9]\d{8}$/', $stripped) === 1) {
            return '+88'.$stripped;
        }

        if (preg_match('/^8801[3-9]\d{8}$/', $stripped) === 1) {
            return '+'.$stripped;
        }

        return $stripped;
    }

    public function hash(string $tenantId, string $field, string $normalizedValue): string
    {
        $key = config('security.blind_index_key');

        if (! is_string($key) || $key === '') {
            throw new RuntimeException('BLIND_INDEX_KEY is not configured.');
        }

        return hash_hmac('sha256', "{$tenantId}|{$field}|{$normalizedValue}", $key);
    }

    public function last4(string $normalizedValue): ?string
    {
        if ($normalizedValue === '') {
            return null;
        }

        return strlen($normalizedValue) <= 4
            ? $normalizedValue
            : substr($normalizedValue, -4);
    }
}
