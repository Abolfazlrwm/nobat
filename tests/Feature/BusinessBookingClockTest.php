<?php

use App\Jobs\SendReminderSms;
use App\Jobs\SendWaitlistPromoSms;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\WaitlistEntry;
use App\Models\WorkingHour;
use App\Services\Booking\BookingClock;
use App\Services\Booking\SlotGenerator;
use App\Services\Sms\SmsManager;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Queue;
use Inertia\Testing\AssertableInertia;

beforeEach(function () {
    Queue::fake();
    // Friday in UTC, already Saturday 00:10 in Tehran.
    $this->travelTo(CarbonImmutable::parse('2030-01-04 20:40:00', 'UTC'));
    $this->clinic = $this->makeBusiness();
    $this->clinic->booking_timezone = BookingClock::Tehran;
    $this->clinic->save();
    $this->staff = $this->addStaff($this->clinic);
    $this->service = $this->serviceOf($this->clinic);
    $this->clinic->workingHours()->create([
        'staff_id' => $this->staff->id,
        'weekday' => WorkingHour::SATURDAY,
        'starts_at' => '00:00',
        'ends_at' => '04:00',
    ]);
    $this->params = ['business' => $this->clinic->slug, 'service_id' => $this->service->id];
    $this->payload = $this->validBookingPayload(
        $this->clinic,
        $this->service,
        CarbonImmutable::parse('2030-01-05 01:00:00', 'Asia/Tehran'),
        $this->staff->id,
    );
});

it('applies notice and the booking horizon per business without changing the worker clock', function () {
    $legacy = $this->makeBusiness();
    $otherStaff = $this->addStaff($legacy);
    $otherService = $this->serviceOf($legacy);
    $generator = new SlotGenerator(leadTimeMinutes: 30, maxAdvanceDays: 0);

    expect($legacy->refresh()->booking_timezone)->toBe(BookingClock::Utc)
        ->and($generator->firstAvailableDay($legacy, $otherService, null))->toBeEmpty()
        ->and($generator->firstAvailableDay($this->clinic, $this->service, null)->first()->startsAt->toIso8601String())->toBe('2030-01-05T01:00:00+03:30')
        ->and($generator->firstAvailableDay($this->clinic, $otherService, null))->toBeEmpty()
        ->and($generator->firstAvailableDay($this->clinic, $this->service, $otherStaff))->toBeEmpty()
        ->and(now()->toDateTimeString())->toBe('2030-01-04 20:40:00');

    $this->getJson(route('businesses.slots', $this->params + ['next_available' => 1]))
        ->assertOk()->assertJsonPath('date', '2030-01-05')->assertJsonPath('timezone', 'Asia/Tehran')
        ->assertJsonPath('slots.0.starts_at', '2030-01-05T01:00:00')->assertJsonCount(3, 'slots');
    $this->getJson(route('businesses.slots', ['business' => $legacy->slug, 'service_id' => $otherService->id, 'next_available' => 1]))
        ->assertOk()->assertJsonPath('timezone', 'UTC')->assertJsonPath('slots.0.label', '09:00');
});

it('shares the clinic day with its preview and ignores another business in a manager request', function () {
    $other = $this->makeBusiness();
    $this->get(route('businesses.show', $other->slug))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('business.timezone', 'UTC')
        ->where('business.booking_today', '2030-01-04'));

    $clinicDay = fn (AssertableInertia $page) => $page
        ->where('business.id', $this->clinic->id)
        ->where('business.timezone', 'Asia/Tehran')
        ->where('business.booking_today', '2030-01-05');
    $this->get(route('businesses.show', $this->clinic->slug))->assertInertia($clinicDay);
    $this->actingAs($this->clinic->owner)
        ->get(route('business-profile.edit', ['business_id' => $other->id]))
        ->assertInertia($clinicDay);
});

it('rejects elapsed local times and offset-bearing labels on local schedules', function () {
    foreach (['2030-01-05T00:00:00', '2030-01-05T01:00:00Z'] as $label) {
        $this->post(route('bookings.store', $this->clinic->slug), ['starts_at' => $label] + $this->payload)
            ->assertSessionHasErrors('starts_at');
    }

    expect($this->clinic->appointments()->count())->toBe(0);
});

it('keeps recurring wall times, stores UTC and exports the same instant to calendars', function () {
    $url = route('bookings.store', $this->clinic->slug);
    $this->post($url, $this->payload + ['repeat_weeks' => 2])->assertSessionHasNoErrors();
    $visits = $this->clinic->appointments()->orderBy('starts_at')->get();
    expect($visits)->toHaveCount(2)
        ->and($visits[0]->starts_at->toDateTimeString())->toBe('2030-01-04 21:30:00')
        ->and($visits[0]->ends_at->toDateTimeString())->toBe('2030-01-04 22:30:00')
        ->and($visits[1]->starts_at->toDateTimeString())->toBe('2030-01-11 21:30:00');

    // A series identifier alone must never pull another tenant's visit into the receipt.
    $other = $this->makeBusiness();
    $foreign = $this->createAppointment($this->addStaff($other), $this->serviceOf($other), CarbonImmutable::parse('2030-01-07 09:00:00', 'UTC'));
    $foreign->forceFill(['series_token' => $visits[0]->series_token])->save();

    $this->get(route('bookings.show', $visits[0]->code))->assertInertia(fn (AssertableInertia $page) => $page
        ->has('series', 1)
        ->where('appointment.timezone', 'Asia/Tehran')
        ->where('appointment.starts_at', '2030-01-05T01:00:00')
        ->where('series.0.starts_at', '2030-01-12T01:00:00')
        ->where('gcal_url', fn ($url) => str_contains($url, '20300104T213000Z/20300104T223000Z')));
    $this->get(route('bookings.ics', $visits[0]->code))->assertOk()->assertSee('DTSTART:20300104T213000Z');
    $this->getJson(route('businesses.slots', $this->params + ['date' => '2030-01-05']))
        ->assertJsonPath('slots.0.label', '02:00');
    $this->post($url, $this->payload)->assertSessionHasErrors('starts_at');
    expect($this->clinic->appointments()->count())->toBe(2);
});

it('matches waitlists by local day and checks reschedule conflicts in UTC', function () {
    $waitlist = route('waitlist.store', $this->clinic->slug);
    $this->postJson($waitlist, $this->payload + ['desired_date' => '2030-01-04'])->assertJsonValidationErrors('desired_date');
    $this->postJson($waitlist, $this->payload + ['desired_date' => '2030-01-05'])->assertCreated();
    $this->post(route('bookings.store', $this->clinic->slug), $this->payload)->assertSessionHasNoErrors();
    expect($this->clinic->waitlistEntries()->sole()->status)->toBe(WaitlistEntry::STATUS_BOOKED);

    $visit = $this->clinic->appointments()->sole();
    $this->createAppointment($this->staff, $this->service, CarbonImmutable::parse('2030-01-04 22:30:00', 'UTC'));
    $this->postJson($waitlist, ['customer_phone' => '09120000000', 'desired_date' => '2030-01-05'] + $this->payload)->assertCreated();
    $move = route('bookings.reschedule', $visit->code);
    $this->patch($move, ['starts_at' => '2030-01-05T02:00:00'] + $this->payload)->assertSessionHasErrors('starts_at');
    Queue::assertNotPushed(SendWaitlistPromoSms::class);
    $this->patch($move, ['starts_at' => '2030-01-05T03:00:00'] + $this->payload)->assertSessionHas('success');
    expect($visit->refresh()->starts_at->toDateTimeString())->toBe('2030-01-04 23:30:00');
    Queue::assertPushed(SendWaitlistPromoSms::class, 1);
});

it('selects reminders by elapsed time but sends the local day and hour', function () {
    $visit = $this->createAppointment($this->staff, $this->service, CarbonImmutable::parse('2030-01-04 21:30:00', 'UTC'), Appointment::STATUS_CONFIRMED);
    $this->artisan('nobat:send-reminders', ['--within' => 1])->assertSuccessful();
    Queue::assertPushed(SendReminderSms::class, fn (SendReminderSms $job) => $job->appointment->is($visit));

    $sms = $this->mock(SmsManager::class);
    $sms->shouldReceive('send')->once()->withArgs(fn (string $phone, string $text) => $phone === $visit->customer_phone
        && str_contains($text, '2030-01-05 at 01:00'));
    (new SendReminderSms($visit, 'en'))->handle($sms);
});

it('keeps the payment hold absolute and freezes the local invoice label', function (string $outcome) {
    $this->clinic->update(['payment_required' => true, 'payment_deadline_minutes' => 15]);
    $this->post(route('bookings.store', $this->clinic->slug), $this->payload)->assertSessionHasNoErrors();
    $visit = $this->clinic->appointments()->sole();
    expect($visit->payment_expires_at->toDateTimeString())->toBe('2030-01-04 20:55:00');
    $this->get(route('bookings.show', $visit->code))->assertInertia(fn (AssertableInertia $page) => $page
        ->where('appointment.payment_expires_at', '2030-01-05T00:25:00'));
    $this->get(route('payments.initiate', $visit->code))->assertRedirect();
    $payment = $visit->payments()->sole();
    expect($visit->invoice->snapshot['timezone'])->toBe('Asia/Tehran')
        ->and($visit->invoice->snapshot['starts_at'])->toBe('2030-01-05T01:00:00');

    if ($outcome === 'expired') {
        $this->travel(16)->minutes();
        $this->artisan('nobat:release-expired-holds')->assertSuccessful();
        expect($visit->refresh()->status)->toBe(Appointment::STATUS_EXPIRED);
        $this->getJson(route('businesses.slots', $this->params + ['date' => '2030-01-05']))
            ->assertJsonPath('slots.0.label', '01:00');

        return;
    }

    $callback = route('payments.callback', ['Authority' => $payment->authority, 'Status' => $outcome === 'declined' ? 'NOK' : 'OK']);
    $this->get($callback)->assertRedirect();
    if ($outcome === 'declined') {
        expect($payment->refresh()->status)->toBe(Payment::STATUS_FAILED)
            ->and($visit->refresh()->status)->toBe(Appointment::STATUS_PENDING_PAYMENT);

        return;
    }

    $ref = $payment->refresh()->ref_id;
    $this->get($callback)->assertRedirect();
    expect($ref)->not->toBeNull()
        ->and($payment->refresh()->ref_id)->toBe($ref)
        ->and($visit->payments()->where('status', Payment::STATUS_PAID)->count())->toBe(1)
        ->and($visit->refresh()->status)->toBe(Appointment::STATUS_CONFIRMED);
})->with(['duplicate', 'declined', 'expired']);
