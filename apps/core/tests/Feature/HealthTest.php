<?php

use function Pest\Laravel\get;
use function Pest\Laravel\getJson;

it('reports healthy on the framework health endpoint', function (): void {
    get('/up')->assertOk();
});

it('returns service status on the root route', function (): void {
    getJson('/')
        ->assertOk()
        ->assertExactJson(['service' => 'smartmanpower-core', 'status' => 'ok']);
});

it('serves the versioned api ping', function (): void {
    getJson('/api/v1/ping')
        ->assertOk()
        ->assertExactJson(['status' => 'ok']);
});
