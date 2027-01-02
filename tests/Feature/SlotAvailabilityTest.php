<?php

use App\Models\Appointment;
use App\Models\WorkingHour;
use App\Services\Booking\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

covers(SlotGenerator::class);

it('generates one slot per hour inside a four-hour window', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $this->addStaff($business);
    $date = $this->nextOpenDate();

    $slots = generator()->generate($business, $service, null, $date);

    // Window is 09:00-13:00 with a 60 minute service => 4 slots.
    expect($slots)->toHaveCount(4)
        ->and($slots->first()->startsAt->format('H:i'))->toBe('09:00')
        ->and($slots->last()->startsAt->format('H:i'))->toBe('12:00');
});

it('returns no slots on the weekly day off', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $friday = nextDateWithWeekday(WorkingHour::FRIDAY);

    $slots = generator()->generate($business, $service, null, $friday);

    expect($slots)->toBeEmpty();
});

it('removes slots that overlap an existing appointment', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();

    $this->createAppointment($staff, $service, $this->slotAt($date, '10:00'));

    $slots = generator()->generate($business, $service, $staff, $date);

    expect($slots->pluck('startsAt')->map->format('H:i')->all())
        ->toBe(['09:00', '11:00', '12:00']);
});

it('keeps a slot free for other staff while one member is busy', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $busy = $this->addStaff($business, 'همکار اول');
    $free = $this->addStaff($business, 'همکار دوم');
    $date = $this->nextOpenDate();

    $this->createAppointment($busy, $service, $this->slotAt($date, '10:00'));

    $slots = generator()->generate($business, $service, null, $date);
    $tenOclock = $slots->first(fn ($slot) => $slot->startsAt->format('H:i') === '10:00');

    expect($tenOclock->staffIds)->toBe([$free->id])
        ->and($slots->first()->staffIds)->toContain($busy->id);
});

it('drops past and too-soon slots when booking for today', function () {
    // Freeze the clock on a Monday mid-morning so the assertion is deterministic.
    CarbonImmutable::setTestNow(CarbonImmutable::parse('next monday')->setTime(10, 30));

    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $this->addStaff($business);

    $slots = generator()->generate($business, $service, null, CarbonImmutable::today());

    $cutoff = CarbonImmutable::now()->addMinutes(30);

    expect($slots)->not->toBeEmpty();

    foreach ($slots as $slot) {
        expect($slot->startsAt->greaterThanOrEqualTo($cutoff))->toBeTrue();
    }

    CarbonImmutable::setTestNow();
});

it('returns nothing beyond the booking horizon', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);

    $slots = generator()->generate($business, $service, null, CarbonImmutable::today()->addDays(15));

    expect($slots)->toBeEmpty();
});

it('prefers staff specific hours over business defaults', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();

    // This member only works the second half of the day.
    $business->workingHours()->create([
        'staff_id' => $staff->id,
        'weekday' => WorkingHour::weekdayFromCarbon($date),
        'starts_at' => '17:00',
        'ends_at' => '20:00',
    ]);

    $slots = generator()->generate($business, $service, $staff, $date);

    expect($slots->first()->startsAt->format('H:i'))->toBe('17:00')
        ->and($slots)->toHaveCount(3);
});

it('ignores cancelled appointments when freeing slots', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();

    $this->createAppointment($staff, $service, $this->slotAt($date, '10:00'), Appointment::STATUS_CANCELLED);

    $slots = generator()->generate($business, $service, $staff, $date);

    expect($slots)->toHaveCount(4);
});

it('shows the union of individual schedules once with only the available staff', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $default = $this->addStaff($business);
    $custom = $this->addStaff($business);
    $inactive = $this->addStaff($business);
    $inactive->update(['is_active' => false]);
    $date = $this->nextOpenDate();

    foreach ([[$custom, '11:00', '15:00'], [$inactive, '15:00', '16:00']] as [$staff, $start, $end]) {
        $business->workingHours()->create([
            'staff_id' => $staff->id,
            'weekday' => WorkingHour::weekdayFromCarbon($date),
            'starts_at' => $start,
            'ends_at' => $end,
        ]);
    }
    $this->createAppointment($custom, $service, $this->slotAt($date, '12:00'));

    $slots = $this->getJson(route('businesses.slots', [
        'business' => $business->slug,
        'service_id' => $service->id,
        'date' => $date->toDateString(),
    ]))->assertOk()->json('slots');

    expect(array_column($slots, 'label'))->toBe(['09:00', '10:00', '11:00', '12:00', '13:00', '14:00'])
        ->and(array_column($slots, 'staff_ids'))->toBe([
            [$default->id], [$default->id], [$default->id, $custom->id], [$default->id], [$custom->id], [$custom->id],
        ]);
});

it('enforces the minimum booking notice across midnight', function () {
    $this->travelTo(CarbonImmutable::parse('2030-01-05 23:45:00'));
    $business = $this->makeBusiness();
    $staff = $this->addStaff($business);
    $tomorrow = CarbonImmutable::tomorrow();
    $business->workingHours()->create([
        'staff_id' => $staff->id,
        'weekday' => WorkingHour::weekdayFromCarbon($tomorrow),
        'starts_at' => '00:00',
        'ends_at' => '03:00',
    ]);

    $slots = generator()->generate($business, $this->serviceOf($business), $staff, $tomorrow);

    expect($slots->pluck('startsAt')->map->format('H:i')->all())->toBe(['01:00', '02:00']);
});

it('suggests the first bookable day without creating a reservation', function () {
    // Thursday is full (less than the required notice); Friday is closed.
    $this->travelTo(CarbonImmutable::parse('2030-01-03 12:55:00'));
    $business = $this->makeBusiness();
    $staff = $this->addStaff($business);
    $service = $this->serviceOf($business);
    $saturday = CarbonImmutable::parse('2030-01-05');
    $this->createAppointment($staff, $service, $saturday->setTime(9, 0));
    $url = ['business' => $business->slug, 'service_id' => $service->id, 'staff_id' => $staff->id];

    $suggestion = $this->getJson(route('businesses.slots', $url + ['next_available' => 1]))->assertOk()
        ->assertJsonPath('date', '2030-01-05')->assertJsonPath('slots.0.label', '10:00')->json();
    expect($suggestion)->toBe($this->getJson(route('businesses.slots', $url + ['date' => '2030-01-05']))->json())
        ->and(Appointment::count())->toBe(1);
});

it('does not look past the configured booking horizon or outside the selected staff schedule', function () {
    $this->travelTo(CarbonImmutable::parse('2030-01-03 13:00:00'));
    config(['nobat.booking.max_advance_days' => 1]);
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $selected = $this->addStaff($business);
    $other = $this->addStaff($business);
    // Friday is closed except for this other staff member.
    $business->workingHours()->create(['staff_id' => $other->id, 'weekday' => WorkingHour::FRIDAY, 'starts_at' => '15:00', 'ends_at' => '17:00']);
    $params = ['business' => $business->slug, 'service_id' => $service->id, 'next_available' => 1];

    $this->getJson(route('businesses.slots', $params + ['staff_id' => $selected->id]))->assertOk()
        ->assertJsonPath('date', null)->assertJsonCount(0, 'slots');
    $this->getJson(route('businesses.slots', $params))->assertOk()
        ->assertJsonPath('date', '2030-01-04')->assertJsonPath('slots.0.staff_ids', [$other->id]);
});

it('uses the same bounded number of reads even when only the last day has capacity', function () {
    $this->travelTo(CarbonImmutable::parse('2030-01-03 18:00:00'));
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $business->workingHours()->delete();
    $business->workingHours()->create(['weekday' => WorkingHour::THURSDAY, 'starts_at' => '09:00', 'ends_at' => '10:00']);
    $this->createAppointment($staff, $service, CarbonImmutable::today()->addWeek()->setTime(9, 0));

    DB::enableQueryLog();
    try {
        DB::flushQueryLog();
        $slots = generator()->firstAvailableDay($business, $service, null);
        $readCount = count(DB::getQueryLog());
    } finally {
        DB::disableQueryLog();
        DB::flushQueryLog();
    }

    expect($slots->first()?->startsAt->toDateString())->toBe('2030-01-17')->and($readCount)->toBe(3);
});

it('scopes service assignments and enforces them for explicit and automatic booking', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $other = $this->addStaff($business);
    $assigned = $this->addStaff($business);
    $foreign = $this->addStaff($this->makeBusiness());
    $url = route('services.update', $service);
    $fields = $service->only('name', 'duration_minutes', 'price', 'is_active');
    $this->actingAs($business->owner)->put($url, $fields + ['staff_ids' => [$foreign->id]])->assertSessionHasErrors('staff_ids');
    expect($service->refresh()->staff_ids)->toBeNull();
    $this->put($url, $fields + ['staff_ids' => [$assigned->id]])->assertSessionHasNoErrors();
    $date = $this->nextOpenDate();
    $params = ['business' => $business->slug, 'service_id' => $service->id, 'date' => $date->toDateString()];
    $this->getJson(route('businesses.slots', $params))->assertJsonPath('slots.0.staff_ids', [$assigned->id]);
    $this->getJson(route('businesses.slots', $params + ['staff_id' => $other->id]))->assertJsonCount(0, 'slots');
    $payload = $this->validBookingPayload($business, $service, $date->setTime(10, 0), $other->id);
    $this->post(route('bookings.store', $business->slug), $payload)->assertSessionHasErrors('starts_at');
    $this->post(route('bookings.store', $business->slug), ['staff_id' => null] + $payload)->assertSessionHasNoErrors();
    expect($business->appointments()->sole()->staff_id)->toBe($assigned->id);
    $this->put($url, $fields + ['staff_ids' => []])->assertSessionHasNoErrors();
    $this->getJson(route('businesses.slots', $params))->assertJsonCount(0, 'slots');
    $this->put($url, $fields + ['staff_ids' => null])->assertSessionHasNoErrors();
    $this->getJson(route('businesses.slots', $params))->assertJsonCount(2, 'slots.0.staff_ids');
});
