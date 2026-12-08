<?php

use App\Models\User;

/*
 * Paginator links carry translated labels ("pagination.previous/next").
 * Without lang/<locale>/pagination.php every paginated dashboard list showed
 * the raw translation keys as button text.
 */
it('labels the pagination buttons in the active locale', function (string $locale, string $previous, string $next) {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    foreach (range(0, 20) as $i) {
        $this->createAppointment($staff, $service, $this->nextOpenDate()->addDays(intdiv($i, 4))->setTime(9 + $i % 4, 0));
    }
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->withCookie('nobat_locale', $locale)
        ->get(route('appointments.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->where('appointments.links.0.label', $previous)
            ->where('appointments.links', fn ($links) => collect($links)->last()['label'] === $next)
        );
})->with([
    'fa' => ['fa', 'قبلی', 'بعدی'],
    'en' => ['en', '&laquo; Previous', 'Next &raquo;'],
    'ar' => ['ar', 'السابق', 'التالي'],
]);
