<?php

namespace App\Domain\Recruitment\Models;

use App\Domain\Agency\Models\Branch;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\SubAgentFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Field agent / sub-agent who refers candidates to the agency (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $code
 * @property string|null $phone
 * @property string|null $email
 * @property string|null $district
 * @property string|null $branch_id
 * @property bool $is_active
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class SubAgent extends Model
{
    /** @use HasFactory<SubAgentFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'name',
        'code',
        'phone',
        'email',
        'district',
        'branch_id',
        'is_active',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    protected static function newFactory(): SubAgentFactory
    {
        return SubAgentFactory::new();
    }
}
