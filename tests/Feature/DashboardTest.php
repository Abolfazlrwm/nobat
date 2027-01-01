<?php

use App\Models\Appointment;
use App\Models\User;
use Carbon\CarbonImmutable;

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

it('keeps the next confirmed visit scoped even beyond the preview and filters pending work by date', function () {
    $day = CarbonImmutable::parse('2030-06-08 08:00:00');
    $this->travelTo($day);
    $mine = $this->makeBusiness();
    $staff = $this->addStaff($mine);
    $service = $this->serviceOf($mine);
    $other = $this->makeBusiness();
    $outsider = $this->addStaff($other);
    $this->createAppointment($outsider, $this->serviceOf($other), $day->addHour(), Appointment::STATUS_CONFIRMED);
    $this->createAppointment($outsider, $this->serviceOf($other), $day->addHours(2));
    $this->createAppointment($staff, $service, $day->subHour(), Appointment::STATUS_CONFIRMED);
    $this->createAppointment($staff, $service, $day->addHour(), Appointment::STATUS_CANCELLED);
    $this->createAppointment($staff, $service, $day->addHours(2), Appointment::STATUS_PENDING_PAYMENT);
    foreach (range(3, 7) as $offset) {
        $this->createAppointment($staff, $service, $day->addHours($offset));
    }
    $next = $this->createAppointment($staff, $service, $day->addHours(8), Appointment::STATUS_CONFIRMED);
    $this->createAppointment($staff, $service, $day->addDays(7));

    $this->actingAs(User::findOrFail($mine->owner_id));
    $this->get(route('dashboard', ['business_id' => $other->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('business_id', null)
            ->where('next_confirmed.id', $next->id)
            ->missing('next_confirmed.customer_phone')
            ->missing('today_appointments.0.customer_phone')
            ->where('stats.pending_count', 6)
            ->where('stats.week_count', 9)
            ->has('upcoming', 5)
            ->where('upcoming.0.status', Appointment::STATUS_PENDING));

    $this->get(route('appointments.index', [
        'date' => $day->toDateString(),
        'status' => Appointment::STATUS_PENDING,
        'business_id' => $other->id,
    ]))->assertInertia(fn ($page) => $page
        ->where('filters.business_id', null)
        ->where('appointments.total', 5)
        ->where('appointments.data.0.status', Appointment::STATUS_PENDING));
});

it('keeps the selected business on the admin dashboard and pending queue', function () {
    $admin = User::factory()->create();
    $admin->assignRole(User::ROLE_SUPER_ADMIN);
    $first = $this->makeBusiness();
    $second = $this->makeBusiness();
    $day = $this->nextOpenDate()->setTime(10, 0);
    $this->createAppointment($this->addStaff($first), $this->serviceOf($first), $day, Appointment::STATUS_CONFIRMED);
    $pending = $this->createAppointment($this->addStaff($second), $this->serviceOf($second), $day);
    $this->actingAs($admin);
    $this->get(route('dashboard', ['business_id' => $second->id]))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('next_confirmed', null)
            ->where('business_id', $second->id)
            ->where('stats.pending_count', 1));
    $this->get(route('appointments.index', ['business_id' => $second->id]))
        ->assertInertia(fn ($page) => $page
            ->where('filters.business_id', $second->id)
            ->where('appointments.total', 1)
            ->where('appointments.data.0.id', $pending->id));
});

it('never shows a colleague’s earlier appointment to a staff member', function () {
    $staffUser = User::factory()->create();
    $staffUser->assignRole(User::ROLE_STAFF);
    $business = $this->makeBusiness();
    $mine = $this->addStaff($business, user: $staffUser);
    $colleague = $this->addStaff($business, 'Other staff');
    $service = $this->serviceOf($business);
    $date = $this->nextOpenDate()->setTime(10, 0);
    $this->createAppointment($colleague, $service, $date, Appointment::STATUS_CONFIRMED);
    $this->createAppointment($colleague, $service, $date->addHours(2));
    $next = $this->createAppointment($mine, $service, $date->addHour(), Appointment::STATUS_CONFIRMED);

    $this->actingAs($staffUser)
        ->get(route('dashboard', ['staff_id' => $colleague->id]))
        ->assertInertia(fn ($page) => $page
            ->where('next_confirmed.id', $next->id)
            ->where('stats.pending_count', 0)
            ->has('upcoming', 1));
});
