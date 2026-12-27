<?php

namespace App\Support\Storage;

use App\Support\Storage\Contracts\DocumentStorage;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

final class S3DocumentStorage implements DocumentStorage
{
    public function generateKey(string $tenantId, string $fileId, string $domain = 'documents'): string
    {
        return "tenants/{$tenantId}/{$domain}/{$fileId}";
    }

    /**
     * @return array{url: string, headers: array<string, string>, expires_at: string}
     */
    public function presignUpload(string $key, string $mimeType, int $ttlMinutes): array
    {
        $expiresAt = now()->addMinutes($ttlMinutes);
        $signingDiskName = (string) config('documents.signing_disk', 's3_public');
        $diskName = (string) config('documents.disk', 's3');

        // Use the public signing disk when configured against real S3/MinIO so browsers
        // receive a host-reachable presigned URL. In automated tests with Storage::fake('s3'),
        // Laravel replaces the configured disk with a local adapter that cannot presign.
        $targetDiskName = $this->shouldUseMainDiskForSigning($diskName) ? $diskName : $signingDiskName;
        $disk = Storage::disk($targetDiskName);

        try {
            /** @var array{url: string, headers?: array<string, mixed>} $signed */
            $signed = $disk->temporaryUploadUrl($key, $expiresAt, [
                'ContentType' => $mimeType,
            ]);

            $headers = [];
            foreach ($signed['headers'] ?? [] as $headerName => $value) {
                if (is_string($value)) {
                    $headers[$headerName] = $value;
                } elseif (is_array($value) && isset($value[0]) && is_string($value[0])) {
                    $headers[$headerName] = $value[0];
                }
            }

            if (! isset($headers['Content-Type'])) {
                $headers['Content-Type'] = $mimeType;
            }

            return [
                'url' => $signed['url'],
                'headers' => $headers,
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        } catch (RuntimeException) {
            if (! app()->environment('testing')) {
                throw new RuntimeException("Storage disk [{$targetDiskName}] does not support presigned upload URLs.");
            }

            $bucket = (string) config("filesystems.disks.{$diskName}.bucket", 'smartmanpower');

            return [
                'url' => "https://s3.test/{$bucket}/{$key}?X-Amz-Signature=fake&expires={$expiresAt->timestamp}",
                'headers' => ['Content-Type' => $mimeType],
                'expires_at' => $expiresAt->toIso8601String(),
            ];
        }
    }

    public function exists(string $key): bool
    {
        return $this->disk()->exists($key);
    }

    public function size(string $key): int
    {
        return $this->disk()->size($key);
    }

    public function get(string $key): string
    {
        $contents = $this->disk()->get($key);

        if ($contents === null) {
            throw new RuntimeException("Stored object [{$key}] could not be read.");
        }

        return $contents;
    }

    public function delete(string $key): void
    {
        if ($this->disk()->exists($key)) {
            $this->disk()->delete($key);
        }
    }

    private function disk(): Filesystem
    {
        return Storage::disk((string) config('documents.disk', 's3'));
    }

    private function shouldUseMainDiskForSigning(string $diskName): bool
    {
        if (app()->environment('testing')) {
            return true;
        }

        return config('filesystems.disks.'.$diskName.'.endpoint') === config('filesystems.disks.'.config('documents.signing_disk', 's3_public').'.endpoint');
    }
}
