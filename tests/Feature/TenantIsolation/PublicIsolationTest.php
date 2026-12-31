<?php

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Tests\Support\TenantWorld;

// Public isolation: a guest on the public page of business A sends ids of
// the services, staff, discount codes and bookings of business B. Every
// request must be refused, and neither business may gain or lose a row.

beforeEach(function () {
    Http::fake();
    Queue::fake();
});

it('refuses ids of business B on the public pages of business A', function (string $route) {
    $world = TenantWorld::build();
    $mine = $world->mine;
    $other = $world->other;
    $slug = $mine->business->slug;
    $guest = ['customer_name' => 'alphamark guest', 'customer_phone' => '09121112222'];
    $before = [TenantWorld::footprint($mine->business), TenantWorld::footprint($other->business)];

    $replay = match ($route) {
        'businesses.slots' => function () use ($mine, $other, $slug) {
            $query = ['business' => $slug, 'next_available' => 1];

            $this->getJson(route('businesses.slots', $query + ['service_id' => $other->service->id]))->assertNotFound();
            $this->getJson(route('businesses.slots', $query + ['service_id' => $mine->service->id, 'staff_id' => $other->staff->id]))->assertNotFound();
        },
        'businesses.discount' => function () use ($mine, $other, $slug) {
            $this->getJson(route('businesses.discount', ['business' => $slug, 'code' => $other->discountCode->code, 'service_id' => $mine->service->id]))
                ->assertOk()
                ->assertJson(['valid' => false]);

            $this->getJson(route('businesses.discount', ['business' => $slug, 'code' => $mine->discountCode->code, 'service_id' => $other->service->id]))
                ->assertNotFound();
        },
        'bookings.store' => function () use ($mine, $other, $slug, $guest) {
            $booking = $guest + ['starts_at' => CarbonImmutable::tomorrow()->setTime(11, 0)->format('Y-m-d\TH:i:s')];

            $this->post(route('bookings.store', $slug), $booking + ['service_id' => $other->service->id])->assertNotFound();
            $this->post(route('bookings.store', $slug), $booking + ['service_id' => $mine->service->id, 'staff_id' => $other->staff->id])->assertNotFound();
        },
        'waitlist.store' => function () use ($mine, $other, $slug, $guest) {
            $entry = $guest + ['desired_date' => CarbonImmutable::tomorrow()->format('Y-m-d')];

            $this->post(route('waitlist.store', $slug), $entry + ['service_id' => $other->service->id])->assertNotFound();
            $this->post(route('waitlist.store', $slug), $entry + ['service_id' => $mine->service->id, 'staff_id' => $other->staff->id])->assertNotFound();
        },
        'reviews.store' => function () use ($other, $slug) {
            $this->post(route('reviews.store', $slug), ['code' => $other->completed->code, 'rating' => 5, 'comment' => 'alphamark'])
                ->assertSessionHasErrors('code');
        },
    };

    $replay();

    expect([TenantWorld::footprint($mine->business), TenantWorld::footprint($other->business)])->toBe($before);
})->with(TenantWorld::PUBLIC_SCOPED);
