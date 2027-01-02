<?php

use App\Jobs\SendWaitlistPromoSms;
use App\Models\Appointment;
use App\Models\User;
use App\Models\WaitlistEntry;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;

function waitlistPayload($business, $service, string $date, array $overrides = []): array
{
    return $overrides + [
        'service_id' => $service->id,
        'desired_date' => $date,
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
    ];
}

it('lets a guest join the waitlist for a fully booked day', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $this->post(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertRedirect()
        ->assertSessionHas('success');

    $entry = WaitlistEntry::firstOrFail();

    expect($entry->status)->toBe(WaitlistEntry::STATUS_WAITING)
        ->and($entry->service_id)->toBe($service->id)
        ->and($entry->desired_date->format('Y-m-d'))->toBe($date)
        ->and($entry->business_id)->toBe($business->id);
});

it('answers json signups with a created payload', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $this->postJson(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertStatus(201)
        ->assertJsonPath('status', 'joined');
});

it('rejects a duplicate signup for the same day and service', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $this->postJson(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertStatus(201);

    $this->postJson(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertStatus(409)
        ->assertJsonPath('status', 'duplicate');

    expect(WaitlistEntry::count())->toBe(1);
});

it('validates the desired date is today or later', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $date = CarbonImmutable::yesterday()->format('Y-m-d');

    $this->post(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertSessionHasErrors('desired_date');

    expect(WaitlistEntry::count())->toBe(0);
});

it('shows the waitlist board to the owning manager', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $date,
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);

    $manager = User::find($business->owner_id);

    $this->actingAs($manager)->get(route('waitlist.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/Waitlist')
            ->has('entries.data', 1)
            ->where('counts.waiting', 1));
});

it('marks an entry as notified and cancelled', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $manager = User::find($business->owner_id);

    $entry = $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $this->nextOpenDate()->format('Y-m-d'),
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);

    $this->actingAs($manager)->patchJson(route('waitlist.notify', $entry))->assertRedirect();

    expect($entry->fresh()->status)->toBe(WaitlistEntry::STATUS_NOTIFIED)
        ->and($entry->fresh()->notified_at)->not->toBeNull();

    $this->actingAs($manager)->patchJson(route('waitlist.cancel', $entry))->assertRedirect();

    expect($entry->fresh()->status)->toBe(WaitlistEntry::STATUS_CANCELLED);
});

it('hints the manager about waitlisted customers when a slot frees up', function () {
    Queue::fake();

    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();
    $startsAt = $this->slotAt($date, '10:00');

    $appointment = $this->createAppointment($staff, $service, $startsAt);

    $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $startsAt->format('Y-m-d'),
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);

    $manager = User::find($business->owner_id);

    $this->actingAs($manager)
        ->from(route('appointments.index'))
        ->patch(route('appointments.status', $appointment), ['status' => Appointment::STATUS_CANCELLED])
        ->assertRedirect()
        ->assertSessionHas('info');

    // The freed slot announced itself: the entry flipped to notified and
    // a promo sms went out with the booking url.
    $entry = WaitlistEntry::query()
        ->whereDate('desired_date', $startsAt->format('Y-m-d'))
        ->first();

    expect($entry->status)->toBe(WaitlistEntry::STATUS_NOTIFIED)
        ->and($entry->notified_at)->not->toBeNull();

    Queue::assertPushed(SendWaitlistPromoSms::class, 1);
});

it('closes a waitlist entry as booked when that customer books the day', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $date,
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);

    $payload = $this->validBookingPayload($business, $service, $this->slotAt($this->nextOpenDate(), '09:00'), $staff->id);
    $payload['customer_phone'] = '09123334455';

    $this->post(route('bookings.store', $business->slug), $payload)->assertRedirect();

    expect(WaitlistEntry::first()->status)->toBe(WaitlistEntry::STATUS_BOOKED);
});

it('keeps other managers out of the waitlist actions', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);

    $entry = $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $this->nextOpenDate()->format('Y-m-d'),
        'customer_name' => 'مریم انتظاری',
        'customer_phone' => '09123334455',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);

    $stranger = User::factory()->create();
    $stranger->assignRole(User::ROLE_MANAGER);

    $this->actingAs($stranger)->patchJson(route('waitlist.notify', $entry))->assertForbidden();

    expect($entry->fresh()->status)->toBe(WaitlistEntry::STATUS_WAITING);
});

it('filters the waitlist server-side by tab', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $manager = User::find($business->owner_id);

    $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $this->nextOpenDate()->format('Y-m-d'),
        'customer_name' => 'در انتظار',
        'customer_phone' => '09121111111',
        'status' => WaitlistEntry::STATUS_WAITING,
    ]);
    $business->waitlistEntries()->create([
        'service_id' => $service->id,
        'desired_date' => $this->nextOpenDate()->format('Y-m-d'),
        'customer_name' => 'مطلع شده',
        'customer_phone' => '09122222222',
        'status' => WaitlistEntry::STATUS_NOTIFIED,
    ]);

    $this->actingAs($manager)->get(route('waitlist.index', ['filter' => 'waiting']))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/Waitlist')
            ->has('entries.data', 1)
            ->where('entries.data.0.customer_name', 'در انتظار')
            ->where('filter', 'waiting')
            ->where('counts.waiting', 1)
            ->where('counts.total', 2)
        );
});

it('refuses to collect phone numbers for a deactivated business', function () {
    // Deactivated businesses disappear from the public directory; the
    // waitlist endpoint must not keep harvesting contact details.
    $business = $this->makeBusiness();
    $business->update(['is_active' => false]);
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->format('Y-m-d');

    $this->post(route('waitlist.store', $business->slug), waitlistPayload($business, $service, $date))
        ->assertNotFound();

    expect(WaitlistEntry::count())->toBe(0);
});

it('does not take a waitlist request for an unassigned team member', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $assigned = $this->addStaff($business);
    $other = $this->addStaff($business);
    $service->update(['staff_ids' => [$assigned->id]]);
    $data = waitlistPayload($business, $service, $this->nextOpenDate()->toDateString());
    $url = route('waitlist.store', $business->slug);
    $this->postJson($url, $data + ['staff_id' => $other->id])->assertNotFound();
    expect($business->waitlistEntries()->count())->toBe(0);
    $this->postJson($url, $data + ['staff_id' => $assigned->id])->assertSuccessful();
    expect($business->waitlistEntries()->sole()->staff_id)->toBe($assigned->id);
});
