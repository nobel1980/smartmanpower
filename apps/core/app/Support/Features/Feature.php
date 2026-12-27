<?php

namespace App\Support\Features;

use App\Domain\Platform\Models\Tenant;

/**
 * Ergonomic static entry point: Feature::enabled('ai.ocr').
 */
final class Feature
{
    public static function enabled(string $featureKey, ?Tenant $tenant = null): bool
    {
        return app(FeatureGate::class)->enabled($featureKey, $tenant);
    }

    public static function limit(string $featureKey, ?Tenant $tenant = null): ?int
    {
        return app(FeatureGate::class)->limit($featureKey, $tenant);
    }

    /**
     * @return array<string, bool>
     */
    public static function all(?Tenant $tenant = null): array
    {
        return app(FeatureGate::class)->all($tenant);
    }
}
