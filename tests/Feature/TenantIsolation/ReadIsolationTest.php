<?php

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TenantWorld;

// Read isolation: the manager, a staff member, a customer and an API client
// of business A open every page, export and API list of the application,
// once as is and once with ids of business B forged into the query string.
// No response may contain anything of business B.

beforeEach(function () {
    Http::fake();
    Queue::fake();
});

it('keeps every record of business B out of the response', function (string $route, string $actor, array $query, bool $showsOwnData) {
    $world = TenantWorld::build();
    $mine = $world->mine;
    $parameters = $route === 'customers.show' ? ['phone' => $mine->customerPhone] : [];
    $forged = ['business_id' => $world->other->business->id, 'staff_id' => $world->other->staff->id];

    foreach (['as is' => [], 'with forged ids' => $forged] as $variant => $extra) {
        $url = route($route, $parameters + $query + $extra);

        $response = match ($actor) {
            'api' => $this->withToken($mine->plainApiToken)->getJson($url),
            'staff' => $this->actingAs($mine->staffUser)->get($url),
            'customer' => $this->actingAs($mine->customer)->get($url),
            default => $this->actingAs($mine->owner)->get($url),
        };

        $context = $route.' opened by the '.$actor.' '.$variant;
        $response->assertOk();
        $body = TenantWorld::body($response);

        TenantWorld::assertNoLeak($body, $context);

        if ($showsOwnData && $extra === []) {
            TenantWorld::assertShowsOwnData($body, $context);
        }
    }
})->with(TenantWorld::READS);

it('does not open the profile of a business B customer for business A', function () {
    $world = TenantWorld::build();

    $this->actingAs($world->mine->owner)
        ->get(route('customers.show', ['phone' => $world->other->customerPhone]))
        ->assertNotFound();
});
