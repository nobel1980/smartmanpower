<?php

namespace Database\Factories;

use App\Domain\Agency\Models\StoredFile;
use App\Domain\Platform\Models\Tenant;
use App\Domain\Recruitment\Models\Candidate;
use App\Domain\Recruitment\Models\CandidateDocument;
use App\Domain\Recruitment\Support\DocumentTypeCatalog;
use App\Support\Tenancy\TenantContext;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CandidateDocument>
 */
class CandidateDocumentFactory extends Factory
{
    protected $model = CandidateDocument::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => fn (): string => app(TenantContext::class)->id() ?? Tenant::factory()->create()->id,
            'candidate_id' => Candidate::factory(),
            'file_id' => StoredFile::factory(),
            'document_type' => DocumentTypeCatalog::PASSPORT,
            'title' => 'Passport Copy',
            'issued_at' => now()->subYear()->toDateString(),
            'expires_at' => now()->addMonths(6)->toDateString(),
            'verification_status' => CandidateDocument::STATUS_PENDING,
        ];
    }
}
