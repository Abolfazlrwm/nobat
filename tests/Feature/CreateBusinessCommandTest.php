<?php

use App\Models\Business;
use App\Models\User;
use App\Models\WorkingHour;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;
use Inertia\Testing\AssertableInertia;

/**
 * Arguments for a complete, valid business; each test overrides what it examines.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function onboardingOptions(array $overrides = []): array
{
    return $overrides + [
        'name' => 'کلینیک مهر',
        '--slug' => 'mehr-clinic',
        '--phone' => '021-8877 6655',
        '--owner-name' => 'مریم رضایی',
        '--owner-email' => 'Maryam@Example.com',
        '--no-interaction' => true,
    ];
}

it('creates the business, its manager and a default week in one step', function () {
    $exitCode = Artisan::call('nobat:business:create', onboardingOptions(['--category' => 'medical', '--address' => 'تهران، ونک']));
    $output = Artisan::output();

    $business = Business::query()->where('slug', 'mehr-clinic')->firstOrFail();
    $owner = $business->owner()->firstOrFail();

    expect($exitCode)->toBe(0)
        ->and($business->name)->toBe('کلینیک مهر')
        ->and($business->phone)->toBe('02188776655')
        ->and($business->category)->toBe('medical')
        ->and($business->address)->toBe('تهران، ونک')
        ->and($business->is_active)->toBeTrue()
        ->and($owner->name)->toBe('مریم رضایی')
        ->and($owner->email)->toBe('maryam@example.com')
        ->and($owner->hasRole(User::ROLE_MANAGER))->toBeTrue()
        ->and($business->workingHours()->count())->toBe(6)
        ->and($business->workingHours()->where('weekday', WorkingHour::FRIDAY)->exists())->toBeFalse()
        ->and($business->workingHours()->where('weekday', WorkingHour::THURSDAY)->firstOrFail()->ends_at->format('H:i'))->toBe('13:00')
        ->and($output)->toContain(route('businesses.show', 'mehr-clinic'))
        ->and($output)->toContain('shown only once');

    // The one-time password printed for the operator is the manager's real password.
    preg_match('/Password\s*\.+\s*([A-Za-z0-9]{16})\b/', $output, $match);

    expect($match)->toHaveKey(1)
        ->and(Hash::check($match[1], $owner->password))->toBeTrue();
});

it('hands over a business the new manager can open in the panel', function () {
    Artisan::call('nobat:business:create', onboardingOptions());
    $owner = User::query()->where('email', 'maryam@example.com')->firstOrFail();

    $this->actingAs($owner)
        ->get(route('business-profile.edit'))
        ->assertOk()
        ->assertInertia(fn (AssertableInertia $page) => $page->where('business.slug', 'mehr-clinic'));

    $this->actingAs($owner)->get(route('working-hours.index'))->assertOk();
});

it('lists the new business in the directory at once', function () {
    $this->get(route('home'))->assertOk();

    Artisan::call('nobat:business:create', onboardingOptions());

    $this->get(route('home'))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('businesses.0.slug', 'mehr-clinic'));
});

it('reuses an existing account without touching its password', function () {
    $existing = User::factory()->create(['email' => 'maryam@example.com', 'password' => 'an-old-password']);
    $hash = $existing->password;

    $this->artisan('nobat:business:create', onboardingOptions())
        ->expectsOutputToContain('unchanged, the account already existed')
        ->doesntExpectOutputToContain('shown only once')
        ->assertSuccessful();

    $existing->refresh();

    expect($existing->password)->toBe($hash)
        ->and($existing->hasRole(User::ROLE_MANAGER))->toBeTrue()
        ->and($existing->ownedBusinesses()->value('slug'))->toBe('mehr-clinic');
});

it('refuses an account that already manages a business', function () {
    $business = $this->makeBusiness();

    $this->artisan('nobat:business:create', onboardingOptions(['--owner-email' => $business->owner->email]))
        ->expectsOutputToContain('already manages a business')
        ->assertFailed();

    expect(Business::query()->where('slug', 'mehr-clinic')->exists())->toBeFalse();
});

it('refuses a booking address that is already taken', function () {
    $this->makeBusiness(['slug' => 'mehr-clinic']);

    $this->artisan('nobat:business:create', onboardingOptions())
        ->expectsOutputToContain('The booking address has already been taken.')
        ->assertFailed();

    expect(User::query()->where('email', 'maryam@example.com')->exists())->toBeFalse();
});

it('creates nothing when the input is invalid', function (array $overrides, string $message) {
    $this->artisan('nobat:business:create', onboardingOptions($overrides))
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(Business::query()->count())->toBe(0)
        ->and(User::query()->where('email', 'maryam@example.com')->exists())->toBeFalse();
})->with([
    'no name' => [['name' => ''], 'The name field is required.'],
    'a booking address with a space' => [['--slug' => 'mehr clinic'], 'The booking address field format is invalid.'],
    'a two-letter booking address' => [['--slug' => 'ab'], 'The booking address field must be at least 3 characters.'],
    'a foreign phone' => [['--phone' => '+44 20 7946 0958'], 'Enter an 11-digit Iranian landline or mobile number'],
    'an unknown category' => [['--category' => 'restaurant'], 'The selected category is invalid.'],
    'a malformed e-mail' => [['--owner-email' => 'not-an-email'], 'The manager e-mail field must be a valid email address.'],
]);

it('can skip the default hours and keep the business hidden', function () {
    $this->artisan('nobat:business:create', onboardingOptions(['--without-hours' => true, '--inactive' => true]))
        ->expectsOutputToContain('hidden until a super admin activates it')
        ->assertSuccessful();

    $business = Business::query()->where('slug', 'mehr-clinic')->firstOrFail();

    expect($business->is_active)->toBeFalse()
        ->and($business->workingHours()->count())->toBe(0);
});

it('asks for whatever is missing on an interactive console', function () {
    $this->artisan('nobat:business:create')
        ->expectsQuestion('Business name', 'Mehr Clinic')
        ->expectsQuestion('Booking address /b/...', 'mehr-clinic')
        ->expectsQuestion('Business phone', '09121234567')
        ->expectsQuestion('Manager name', 'Maryam Rezaei')
        ->expectsQuestion('Manager e-mail', 'maryam@example.com')
        ->assertSuccessful();

    expect(Business::query()->where('slug', 'mehr-clinic')->value('phone'))->toBe('09121234567');
});
