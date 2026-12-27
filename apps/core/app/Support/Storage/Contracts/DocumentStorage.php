<?php

namespace App\Support\Storage\Contracts;

interface DocumentStorage
{
    public function generateKey(string $tenantId, string $fileId, string $domain = 'documents'): string;

    /**
     * @return array{url: string, headers: array<string, string>, expires_at: string}
     */
    public function presignUpload(string $key, string $mimeType, int $ttlMinutes): array;

    public function exists(string $key): bool;

    public function size(string $key): int;

    public function get(string $key): string;

    public function delete(string $key): void;
}
