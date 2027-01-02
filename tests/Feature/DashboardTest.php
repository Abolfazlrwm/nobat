<?php

use App\Models\Appointment;
use App\Models\User;

it('redirects guests away from the dashboard', function () {
    $this->get(route('appointments.index'))->assertRedirect(route('login'));
});

it('shows a manager only the appointments of their own business', function () {
    $mine = $this->makeBusiness(['name' => 'کسب‌وکار من']);
    $mineAppointment = $this->createAppointment(
        $this->addStaff($mine),
        $this->serviceOf($mine),
        $this->nextOpenDate()->setTimeFromTimeString('10:00'),
    );

    $other = $this->makeBusiness(['name' => 'کسب‌وکار دیگر']);
    $otherAppointment = $this->createAppointment(
        $this->addStaff($other),
        $this->serviceOf($other),
        $this->nextOpenDate()->setTimeFromTimeString('10:00'),
    );

    $manager = User::query()->whereKey($mine->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->get(route('appointments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/Appointments')
            ->where('appointments.total', 1)
            ->where('appointments.data.0.code', $mineAppointment->code)
        );
});

it('lets a manager confirm a pending appointment', function () {
    $business = $this->makeBusiness();
    $appointment = $this->createAppointment(
        $this->addStaff($business),
        $this->serviceOf($business),
        $this->nextOpenDate()->setTimeFromTimeString('10:00'),
    );

    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->patch(route('appointments.status', $appointment), ['status' => Appointment::STATUS_CONFIRMED])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($appointment->refresh()->status)->toBe(Appointment::STATUS_CONFIRMED);
});

it('freezes appointments that reached a final status', function () {
    $business = $this->makeBusiness();
    $appointment = $this->createAppointment(
        $this->addStaff($business),
        $this->serviceOf($business),
        $this->nextOpenDate()->setTimeFromTimeString('10:00'),
        Appointment::STATUS_CANCELLED,
    );

    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->patch(route('appointments.status', $appointment), ['status' => Appointment::STATUS_COMPLETED])
        ->assertSessionHasErrors('status');

    expect($appointment->refresh()->status)->toBe(Appointment::STATUS_CANCELLED);
});

it('forbids unrelated users from changing appointment status', function () {
    $business = $this->makeBusiness();
    $appointment = $this->createAppointment(
        $this->addStaff($business),
        $this->serviceOf($business),
        $this->nextOpenDate()->setTimeFromTimeString('10:00'),
    );

    $outsider = User::factory()->create();
    $outsider->assignRole(User::ROLE_CUSTOMER);

    $this->actingAs($outsider)
        ->patch(route('appointments.status', $appointment), ['status' => Appointment::STATUS_CONFIRMED])
        ->assertForbidden();
});

it('allows a manager to create a service', function () {
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->post(route('services.store'), [
            'name' => 'ویزیت تست',
            'duration_minutes' => 30,
            'price' => 250_000,
            'is_active' => true,
            'sort_order' => 5,
        ])
        ->assertRedirect()
        ->assertSessionHas('success');

    expect($business->services()->where('name', 'ویزیت تست')->exists())->toBeTrue();
});

it('orders check-ins, restricts the queue and prevents two simultaneous services per specialist', function () {
    \Illuminate\Support\Facades\Queue::fake();
    $business = $this->makeBusiness();
    $other = $this->makeBusiness();
    $operator = User::factory()->create();
    $operator->assignRole(User::ROLE_STAFF);
    $staff = $this->addStaff($business, user: $operator);
    $day = \Carbon\CarbonImmutable::today();
    $service = $this->serviceOf($business);
    $a = $this->createAppointment($staff, $service, $day->setTime(9, 0), 'confirmed');
    $b = $this->createAppointment($staff, $service, $day->setTime(10, 0), 'confirmed');
    $future = $this->createAppointment($staff, $service, $day->addDay(), 'confirmed');
    $this->createAppointment($this->addStaff($business), $service, $day, 'confirmed');
    $this->createAppointment($this->addStaff($other), $this->serviceOf($other), $day, 'confirmed');
    $url = fn ($visit) => route('appointments.status', $visit);
    $arrive = ['reception' => 'arrive'];
    $start = ['reception' => 'start'];
    $this->actingAs($other->owner)->patch($url($a), $arrive)->assertForbidden();
    $this->actingAs($operator)->patch($url($future), $arrive)->assertSessionHasErrors('reception');
    $this->patch($url($a), $start)->assertSessionHasErrors('reception');
    $this->patch($url($b), $arrive)->assertSessionHasNoErrors();
    $this->patch($url($b), $arrive)->assertSessionHasErrors('reception');
    $this->get(route('appointments.index'))->assertInertia(fn ($page) => $page->has('reception', 2)->where('reception.0.id', $b->id));
    $this->patch($url($b), $start)->assertSessionHasNoErrors();
    $this->actingAs($business->owner)->patch($url($a), $arrive)->assertSessionHasNoErrors();
    $this->patch($url($a), $start)->assertSessionHasErrors('reception');
    $this->patch($url($a), ['status' => 'no_show'])->assertSessionHasErrors('status');
    $this->patch($url($b), ['status' => 'completed'])->assertSessionHasNoErrors();
    $this->patch($url($a), $start)->assertSessionHasNoErrors();
    expect($a->refresh()->service_started_at)->not->toBeNull()->and($b->refresh()->status)->toBe('completed');
});

it('records only missed confirmed visits and filters no-shows within the current team', function () {
    $business = $this->makeBusiness();
    $other = $this->makeBusiness();
    $staff = $this->addStaff($business);
    $day = $this->nextOpenDate();
    $visit = $this->createAppointment($staff, $this->serviceOf($business), $day->setTime(9, 0), 'confirmed');
    $pending = $this->createAppointment($staff, $this->serviceOf($business), $day->setTime(10, 0));
    $this->createAppointment($this->addStaff($other), $this->serviceOf($other), $day->setTime(9, 0), 'no_show');
    $url = route('appointments.status', $visit);
    $data = ['status' => 'no_show'];
    $this->actingAs($business->owner)->patch($url, $data)->assertSessionHasErrors('status');
    $this->travelTo($day->setTime(11, 0));
    $this->actingAs($other->owner)->patch($url, $data)->assertForbidden();
    $this->actingAs($business->owner)->patch(route('appointments.status', $pending), $data)->assertSessionHasErrors('status');
    $this->patch($url, $data)->assertSessionHasNoErrors();
    $this->patch($url, $data)->assertSessionHasErrors('status');
    $this->get(route('appointments.index', $data))->assertInertia(fn ($page) => $page
        ->where('appointments.total', 1)->where('appointments.data.0.id', $visit->id)
        ->where('appointments.data.0.can_mark_absent', false));
});
