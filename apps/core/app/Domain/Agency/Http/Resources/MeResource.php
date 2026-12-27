<?php

namespace App\Domain\Agency\Http\Resources;

use App\Domain\Platform\Models\Tenant;
use App\Models\User;
use App\Support\Features\FeatureGate;
use App\Support\Tenancy\TenantContext;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Authenticated user profile with tenant, roles, and sorted capability list.
 * Never exposes secrets (two_factor_secret, two_factor_recovery_codes).
 *
 * @mixin User
 */
final class MeResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var User $user */
        $user = $this->resource;
        $tenant = app(TenantContext::class)->current() ?? Tenant::query()->find($user->tenant_id);

        return [
            'user' => [
                'id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'email_verified_at' => $user->email_verified_at?->toIso8601String(),
                'two_factor_enabled' => $user->hasConfirmedTwoFactor(),
            ],
            'tenant' => $tenant !== null ? [
                'id' => $tenant->id,
                'name' => $tenant->name,
                'slug' => $tenant->slug,
                'status' => $tenant->status,
            ] : null,
            'roles' => $user->getRoleNames()->values()->all(),
            'capabilities' => $user->getAllPermissions()
                ->pluck('name')
                ->unique()
                ->sort()
                ->values()
                ->all(),
            'features' => $tenant !== null ? app(FeatureGate::class)->all($tenant) : [],
        ];
    }
}
