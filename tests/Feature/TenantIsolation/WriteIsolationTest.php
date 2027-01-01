<?php

use App\Models\WebhookEndpoint;
use App\Models\WorkingHour;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\Support\TenantWorld;

// Write isolation: the manager of business A replays every route that
// changes the record in its URL on a record of business B, and sends every
// create form with the id of business B forged in. The payloads pass
// validation, so only authorization stands in the way, and not a single row
// of business B may change.

beforeEach(function () {
    Http::fake();
    Queue::fake();
});

dataset('records of business B', fn () => collect(TenantWorld::WRITES)
    ->map(fn (array $case, string $route): array => [$route, ...$case])
    ->all());

it('refuses to change a record of business B', function (string $route, string $method, string $parameter, array $payload) {
    $world = TenantWorld::build();
    $before = TenantWorld::footprint($world->other->business);
    $url = route($route, [$parameter => $world->other->record($parameter)]);

    $response = str_starts_with($route, 'api.')
        ? $this->withToken($world->mine->plainApiToken)->json(strtoupper($method), $url, $payload)
        : $this->actingAs($world->mine->owner)->call(strtoupper($method), $url, $payload);

    expect($response->getStatusCode())->toBeIn([403, 404], $route.' answered '.$response->getStatusCode())
        ->and(TenantWorld::footprint($world->other->business))->toBe($before);
})->with('records of business B');

it('keeps the manager of business A out of platform administration', function () {
    $world = TenantWorld::build();

    foreach (TenantWorld::routesIn('admin') as $route) {
        $this->actingAs($world->mine->owner)->get(route($route))->assertForbidden();
    }
});

it('saves a create form for business A even when it names business B', function (string $route) {
    $world = TenantWorld::build();
    $mine = $world->mine;
    $other = $world->other;
    $forged = ['business_id' => $other->business->id];
    $before = TenantWorld::footprint($other->business);

    $replay = match ($route) {
        'business-profile.update' => function () use ($mine, $forged) {
            $this->patch(route('business-profile.update'), $forged + ['name' => 'alphamark renamed', 'phone' => '02188776655'])
                ->assertSessionHasNoErrors();

            expect($mine->business->fresh()->name)->toBe('alphamark renamed');
        },
        'services.store' => function () use ($mine, $forged) {
            $this->post(route('services.store'), $forged + [
                'name' => 'alphamark new service',
                'duration_minutes' => 30,
                'price' => 100_000,
                'is_active' => true,
            ])->assertSessionHasNoErrors();

            expect($mine->business->services()->where('name', 'alphamark new service')->exists())->toBeTrue();
        },
        'staff.store' => function () use ($mine, $forged) {
            $this->post(route('staff.store'), $forged + ['name' => 'alphamark new staff', 'is_active' => true])
                ->assertSessionHasNoErrors();

            expect($mine->business->staff()->where('name', 'alphamark new staff')->exists())->toBeTrue();
        },
        'discounts.store' => function () use ($mine, $forged) {
            $this->post(route('discounts.store'), $forged + ['code' => 'ALPHAMARK30', 'type' => 'percent', 'value' => 30, 'is_active' => true])
                ->assertSessionHasNoErrors();

            expect($mine->business->discountCodes()->where('code', 'ALPHAMARK30')->exists())->toBeTrue();
        },
        'working-hours.store' => function () use ($mine, $forged) {
            $this->post(route('working-hours.store'), $forged + [
                'windows' => [['weekday' => WorkingHour::SATURDAY, 'starts_at' => '08:00', 'ends_at' => '12:00']],
            ])->assertSessionHasNoErrors();

            expect(WorkingHour::query()->whereKey($mine->workingHour->id)->exists())->toBeFalse()
                ->and($mine->business->workingHours()->count())->toBe(1);
        },
        'gallery.store' => function () use ($mine, $forged) {
            Storage::fake('public');

            $this->post(route('gallery.store'), $forged + ['photos' => [TenantWorld::photoUpload()]])
                ->assertSessionHasNoErrors();

            expect($mine->business->photos()->count())->toBe(2);
        },
        'gallery.reorder' => function () use ($other, $forged) {
            $this->patch(route('gallery.reorder'), $forged + ['ids' => [$other->photo->id]])
                ->assertSessionHasErrors('ids');
        },
        'webhooks.store' => function () use ($mine, $forged) {
            TenantWorld::fakePublicDns();

            $this->post(route('webhooks.store'), $forged + [
                'url' => 'https://hooks.example.test/alphamark-new',
                'events' => [WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
            ])->assertSessionHasNoErrors();

            expect($mine->business->webhookEndpoints()->where('url', 'https://hooks.example.test/alphamark-new')->exists())->toBeTrue();
        },
    };

    $this->actingAs($mine->owner);
    $replay();

    expect(TenantWorld::footprint($other->business))->toBe($before);
})->with(TenantWorld::CREATES);
