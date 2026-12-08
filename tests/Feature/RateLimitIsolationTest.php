<?php

use App\Models\Appointment;
use Illuminate\Support\Facades\RateLimiter;

/*
 * Every throttled route must count against its own bucket. Laravel's plain
 * `throttle:N,M` middleware keys the counter on domain + client IP only, so
 * all such routes used to share ONE counter per visitor: browsing a gallery
 * or a few calendar days was enough to make the booking POST answer 429.
 */

it('lets a visitor book after browsing the calendar of a business', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();

    // A realistic wizard session: twelve day switches in the calendar.
    for ($i = 0; $i < 12; $i++) {
        $this->getJson(route('businesses.slots', [
            'business' => $business->slug,
            'service_id' => $service->id,
            'date' => $date->toDateString(),
        ]))->assertOk();
    }

    $this->post(route('bookings.store', $business->slug), $this->validBookingPayload($business, $service, $this->slotAt($date, '10:00'), $staff->id))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(Appointment::count())->toBe(1);
});

it('still enforces each route limit on its own bucket', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $appointment = $this->createAppointment($this->addStaff($business), $service, $this->slotAt($this->nextOpenDate(), '10:00'));

    for ($i = 0; $i < 5; $i++) {
        $this->post(route('bookings.guest_cancel', $appointment->code), ['customer_phone' => '09999999999'])->assertRedirect();
    }

    $this->post(route('bookings.guest_cancel', $appointment->code), ['customer_phone' => '09999999999'])->assertTooManyRequests();

    // A different limiter is unaffected by the exhausted cancel bucket.
    $this->get(route('bookings.show', $appointment->code))->assertOk();
});

it('registers a named limiter for every throttled route', function () {
    $routes = collect(app('router')->getRoutes()->getRoutes())
        ->flatMap(fn ($route) => $route->gatherMiddleware())
        ->filter(fn ($middleware) => is_string($middleware) && str_starts_with($middleware, 'throttle:'))
        ->map(fn (string $middleware) => substr($middleware, strlen('throttle:')))
        ->unique()
        ->values();

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $limiter) {
        // A numeric spec (e.g. "10,1") would silently share the visitor-wide counter.
        expect($limiter)->not->toMatch('/^\d/')
            ->and(RateLimiter::limiter($limiter))->not->toBeNull("no limiter named [{$limiter}]");
    }
});
