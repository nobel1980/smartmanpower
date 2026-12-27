<?php

namespace App\Domain\Recruitment\Models;

use App\Domain\Agency\Models\Branch;
use App\Models\User;
use App\Support\Audit\Auditable;
use App\Support\Tenancy\BelongsToTenant;
use Database\Factories\CandidateFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Candidate profile (FORCE RLS; passport & national ID encrypted with HMAC blind indexes).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_code
 * @property string|null $branch_id
 * @property string|null $sub_agent_id
 * @property string|null $created_by
 * @property string $full_name
 * @property string|null $father_name
 * @property string|null $mother_name
 * @property Carbon|null $date_of_birth
 * @property string|null $gender
 * @property string|null $marital_status
 * @property string $nationality
 * @property string|null $religion
 * @property string|null $education_level
 * @property string|null $primary_trade
 * @property string $phone
 * @property string $phone_normalized
 * @property string|null $alternate_phone
 * @property string|null $email
 * @property string|null $district
 * @property string|null $address
 * @property string|null $passport_no_encrypted
 * @property string|null $passport_no_bidx
 * @property string|null $passport_no_last4
 * @property Carbon|null $passport_expiry_date
 * @property string|null $national_id_encrypted
 * @property string|null $national_id_bidx
 * @property string|null $national_id_last4
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 */
class Candidate extends Model
{
    /** @use HasFactory<CandidateFactory> */
    use Auditable, BelongsToTenant, HasFactory, HasUuids, SoftDeletes;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'candidate_code',
        'branch_id',
        'sub_agent_id',
        'created_by',
        'full_name',
        'father_name',
        'mother_name',
        'date_of_birth',
        'gender',
        'marital_status',
        'nationality',
        'religion',
        'education_level',
        'primary_trade',
        'phone',
        'phone_normalized',
        'alternate_phone',
        'email',
        'district',
        'address',
        'passport_no_encrypted',
        'passport_no_bidx',
        'passport_no_last4',
        'passport_expiry_date',
        'national_id_encrypted',
        'national_id_bidx',
        'national_id_last4',
        'notes',
    ];

    /** @var list<string> */
    protected $hidden = [
        'passport_no_encrypted',
        'passport_no_bidx',
        'national_id_encrypted',
        'national_id_bidx',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date_of_birth' => 'date',
            'passport_expiry_date' => 'date',
            'passport_no_encrypted' => 'encrypted',
            'national_id_encrypted' => 'encrypted',
        ];
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /**
     * @return BelongsTo<SubAgent, $this>
     */
    public function subAgent(): BelongsTo
    {
        return $this->belongsTo(SubAgent::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<CandidateSkill, $this>
     */
    public function skills(): HasMany
    {
        return $this->hasMany(CandidateSkill::class)->orderBy('name');
    }

    /**
     * @return HasMany<CandidateExperience, $this>
     */
    public function experiences(): HasMany
    {
        return $this->hasMany(CandidateExperience::class)->orderByDesc('start_date');
    }

    /**
     * @return HasMany<CandidateDocument, $this>
     */
    public function documents(): HasMany
    {
        return $this->hasMany(CandidateDocument::class)->orderByDesc('created_at');
    }

    protected static function newFactory(): CandidateFactory
    {
        return CandidateFactory::new();
    }
}
