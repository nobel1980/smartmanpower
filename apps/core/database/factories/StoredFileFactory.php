<?php

namespace Database\Factories;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Platform\Models\Tenant;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<StoredFile>
 */
class StoredFileFactory extends Factory
{
    protected $model = StoredFile::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $fileId = (string) Str::uuid();
        $tenantId = app(TenantContext::class)->id();

        return [
            'id' => $fileId,
            'tenant_id' => fn (): string => $tenantId ?? Tenant::factory()->create()->id,
            'disk' => 's3',
            'storage_key' => function (array $attributes) use ($fileId): string {
                $resolvedTenantId = is_string($attributes['tenant_id'] ?? null) ? $attributes['tenant_id'] : (string) Str::uuid();

                return "tenants/{$resolvedTenantId}/documents/{$fileId}";
            },
            'original_name' => 'passport.png',
            'mime_type' => 'image/png',
            'size_bytes' => 1024,
            'upload_status' => StoredFile::UPLOAD_UPLOADED,
            'scan_status' => StoredFile::SCAN_CLEAN,
            'scan_engine' => 'stub',
            'scan_message' => 'OK',
            'scanned_at' => now(),
        ];
    }
}
