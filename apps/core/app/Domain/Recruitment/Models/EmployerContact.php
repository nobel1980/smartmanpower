<?php

namespace App\Domain\Recruitment\Models;

use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\EmployerContactFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Contact person for an overseas employer (FORCE RLS).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employer_id
 * @property string $name
 * @property string|null $designation
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $whatsapp
 * @property bool $is_primary
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class EmployerContact extends Model
{
    /** @use HasFactory<EmployerContactFactory> */
    use BelongsToTenant, HasFactory, HasUuids;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'employer_id',
        'name',
        'designation',
        'email',
        'phone',
        'whatsapp',
        'is_primary',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_primary' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Employer, $this>
     */
    public function employer(): BelongsTo
    {
        return $this->belongsTo(Employer::class);
    }

    protected static function newFactory(): EmployerContactFactory
    {
        return EmployerContactFactory::new();
    }
}
