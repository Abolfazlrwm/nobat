<?php

use App\Models\User;

it('renders the working-hours board with hydrated time windows', function () {
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->get(route('working-hours.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/WorkingHours')
            ->where('business.name', $business->name)
            ->where('windows.0.weekday_name', 'شنبه')
            ->where('windows.0.starts_at', '09:00')
            ->where('windows.0.ends_at', '13:00')
        );
});

it('keeps guests away from the working-hours board', function () {
    $this->get(route('working-hours.index'))->assertRedirect(route('login'));
});

it('overrides only the selected date, honours staff leave and keeps existing visits', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $away = $this->addStaff($business);
    $available = $this->addStaff($business);
    $day = $this->nextOpenDate();
    $visit = $this->createAppointment($available, $service, $day->setTime(10, 0));
    $url = route('working-hours.store');
    $this->actingAs($business->owner);
    $draft = ['exceptions' => [
        ['kind' => 'special', 'date' => $day->toDateString(), 'starts_at' => '16:00', 'ends_at' => '17:00'],
        ['kind' => 'leave', 'date' => $day->toDateString(), 'staff_id' => $away->id],
    ]];
    $key = 'hours.impact.'.$business->id;
    $this->post($url, $draft)->assertSessionHasErrors('exceptions');
    $this->post($url, $draft + ['reviewed' => session($key)['version']])->assertSessionHasNoErrors();
    $slot = generator()->generate($business->refresh(), $service, null, $day)->sole();
    expect($slot->startsAt->format('H:i'))->toBe('16:00')->and($slot->staffIds)->toBe([$available->id]);
    $closed = ['date' => $day->toDateString(), 'kind' => 'closed'];
    $this->post($url, ['exceptions' => [$closed]])->assertSessionHasErrors('exceptions');
    $this->post($url, ['exceptions' => [$closed], 'reviewed' => session($key)['version']])->assertSessionHasNoErrors();
    expect(generator()->generate($business->refresh(), $service, null, $day))->toBeEmpty()
        ->and($visit->fresh())->not->toBeNull();
    $this->post($url, ['exceptions' => [$closed, $closed]])->assertSessionHasErrors('exceptions.1.date');
    $foreign = $this->addStaff($this->makeBusiness());
    $this->post($url, ['exceptions' => [['kind' => 'leave', 'date' => $day->toDateString(), 'staff_id' => $foreign->id]]])
        ->assertSessionHasErrors('exceptions.0.staff_id');
    $this->post($url, ['exceptions' => []])->assertSessionHasNoErrors();
    expect(generator()->generate($business->refresh(), $service, $away, $day))->toHaveCount(4);
});

it('rechecks changed visits and warns only about this team before saving leave', function () {
    $business = $this->makeBusiness();
    $other = $this->makeBusiness();
    $staff = $this->addStaff($business);
    $service = $this->serviceOf($business);
    $day = $this->nextOpenDate();
    $this->createAppointment($this->addStaff($other), $this->serviceOf($other), $day->setTime(9, 0));
    $this->createAppointment($this->addStaff($business), $service, $day->setTime(9, 0));
    $this->createAppointment($staff, $service, $day->setTime(9, 0), 'cancelled');
    $visit = $this->createAppointment($staff, $service, $day->setTime(10, 0));
    $data = ['exceptions' => [['kind' => 'leave', 'date' => $day->toDateString(), 'staff_id' => $staff->id]]];
    $url = route('working-hours.store');
    $key = 'hours.impact.'.$business->id;
    $this->actingAs($business->owner)->post($url, $data)->assertSessionHasErrors('exceptions');
    expect(session($key)['count'])->toBe(1)->and(session($key)['visits'][0]['id'])->toBe($visit->id);
    $before = session($key)['version'];
    $this->createAppointment($staff, $service, $day->setTime(11, 0));
    $this->post($url, $data + ['reviewed' => $before])->assertSessionHasErrors('exceptions');
    expect(session($key)['count'])->toBe(2)->and($business->refresh()->schedule_exceptions)->toBeNull();
    $this->post($url, $data + ['reviewed' => session($key)['version']])->assertSessionHasNoErrors();
    expect($business->refresh()->schedule_exceptions)->toHaveCount(1)->and($visit->refresh()->status)->toBe('pending');
});
