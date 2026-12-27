<?php

// Cross-tenant RLS query leakage tests are added to this group in Milestone 1.1.
it('separates the runtime and migrator database roles', function (): void {
    expect(config('database.connections.pgsql.driver'))->toBe('pgsql')
        ->and(config('database.connections.pgsql_migrator.driver'))->toBe('pgsql')
        ->and(config('database.connections.pgsql.username'))
        ->not->toBe('postgres')
        ->and(config('database.connections.pgsql_migrator.username'))
        ->not->toBe(config('database.connections.pgsql.username'));
})->group('tenant-leakage');
