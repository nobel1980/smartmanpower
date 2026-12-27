<?php

namespace App\Support\Audit;

use App\Support\Tenancy\BelongsToTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Append-only, tenant-isolated audit log entry.
 *
 * Immutability is enforced in three layers:
 *   1. Eloquent model events throw LogicException on update/delete.
 *   2. PostgreSQL runtime role has UPDATE and DELETE revoked.
 *   3. PostgreSQL trigger app.forbid_mutation() blocks UPDATE/DELETE even for the owner role.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $event
 * @property string|null $auditable_type
 * @property string|null $auditable_id
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property array<string, mixed>|null $before
 * @property array<string, mixed>|null $after
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property string|null $request_id
 * @property Carbon|null $created_at
 */
class AuditLog extends Model
{
    use BelongsToTenant, HasUuids;

    protected $table = 'audit_logs';

    public const UPDATED_AT = null;

    /** @var list<string> */
    protected $fillable = [
        'tenant_id',
        'event',
        'auditable_type',
        'auditable_id',
        'actor_type',
        'actor_id',
        'before',
        'after',
        'ip_address',
        'user_agent',
        'request_id',
        'created_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'before' => 'array',
            'after' => 'array',
            'created_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::updating(function (): never {
            throw new LogicException('Audit logs are append-only and cannot be modified.');
        });

        static::deleting(function (): never {
            throw new LogicException('Audit logs are append-only and cannot be deleted.');
        });
    }
}
