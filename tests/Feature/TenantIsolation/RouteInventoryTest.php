<?php

use Illuminate\Routing\Route;
use Tests\Support\TenantWorld;

// The isolation contract covers the whole application: every controller
// route is classified in TenantWorld::ROUTES, and every route of a category
// the isolation tests are responsible for is replayed by them.

it('classifies every controller route by how it stays inside one business', function () {
    $registered = collect(app('router')->getRoutes())
        ->filter(fn (Route $route): bool => str_starts_with($route->getActionName(), 'App\\Http\\Controllers\\'))
        ->map(fn (Route $route): string => $route->getName() ?? $route->methods()[0].' '.$route->uri())
        ->unique()
        ->sort()
        ->values()
        ->all();

    $classified = collect(TenantWorld::ROUTES)->keys()->sort()->values()->all();

    expect(array_values(array_diff($registered, $classified)))
        ->toBe([], 'Classify these routes in Tests\Support\TenantWorld::ROUTES and cover them with an isolation test.')
        ->and(array_values(array_diff($classified, $registered)))
        ->toBe([], 'These classified routes no longer exist; remove them from TenantWorld::ROUTES.');
});

it('replays every route the isolation tests are responsible for', function () {
    expect(collect(TenantWorld::READS)->pluck(0)->unique()->sort()->values()->all())->toBe(TenantWorld::routesIn('read'))
        ->and(collect(TenantWorld::WRITES)->keys()->sort()->values()->all())->toBe(TenantWorld::routesIn('write'))
        ->and(collect(TenantWorld::CREATES)->sort()->values()->all())->toBe(TenantWorld::routesIn('create'))
        ->and(collect(TenantWorld::PUBLIC_SCOPED)->sort()->values()->all())->toBe(TenantWorld::routesIn('public-scoped'));
});
