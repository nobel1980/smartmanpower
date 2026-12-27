<?php

namespace App\Domain\Recruitment\Models;

use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\EmployerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Overseas employer company profile (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employer_code
 * @property string $company_name
 * @property string $country
 * @property string|null $city
 * @property string|null $industry
 * @property string|null $license_number
 * @property string|null $website
 * @property string|null $address
 * @property string|null $notes
 * @property bool $is_active
 * @property string|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Employer extends Model
{
    /** @use HasFactory<EmployerFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'employer_code',
        'company_name',
        'country',
        'city',
        'industry',
        'license_number',
        'website',
        'address',
        'notes',
        'is_active',
        'created_by',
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
     * @return HasMany<EmployerContact, $this>
     */
    public function contacts(): HasMany
    {
        return $this->hasMany(EmployerContact::class)
            ->orderByDesc('is_primary')
            ->orderBy('name');
    }

    /**
     * @return HasMany<Demand, $this>
     */
    public function demands(): HasMany
    {
        return $this->hasMany(Demand::class)->orderByDesc('created_at');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    protected static function newFactory(): EmployerFactory
    {
        return EmployerFactory::new();
    }
}
