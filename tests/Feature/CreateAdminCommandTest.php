<?php

use App\Models\Business;
use App\Models\User;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Hash;

it('creates a super admin with a one-time password that signs in', function () {
    $exitCode = Artisan::call('nobat:admin:create', [
        '--email' => 'Operator@Example.com',
        '--name' => 'Platform Operator',
        '--no-interaction' => true,
    ]);
    $output = Artisan::output();
    $admin = User::query()->where('email', 'operator@example.com')->firstOrFail();

    expect($exitCode)->toBe(0)
        ->and($admin->name)->toBe('Platform Operator')
        ->and($admin->isSuperAdmin())->toBeTrue()
        ->and($output)->toContain('shown only once');

    preg_match('/Password\s*\.+\s*([A-Za-z0-9]{16})\b/', $output, $match);

    expect($match)->toHaveKey(1)
        ->and(Hash::check($match[1], $admin->password))->toBeTrue();
});

it('gives the new super admin the platform pages, such as activating a hidden business', function () {
    Artisan::call('nobat:business:create', [
        'name' => 'کلینیک مهر',
        '--slug' => 'mehr-clinic',
        '--phone' => '02188776655',
        '--owner-name' => 'مریم رضایی',
        '--owner-email' => 'maryam@example.com',
        '--inactive' => true,
        '--no-interaction' => true,
    ]);
    Artisan::call('nobat:admin:create', ['--email' => 'operator@example.com', '--name' => 'Platform Operator', '--no-interaction' => true]);

    $admin = User::query()->where('email', 'operator@example.com')->firstOrFail();
    $business = Business::query()->where('slug', 'mehr-clinic')->firstOrFail();

    $this->actingAs($admin)->get(route('businesses.index'))->assertOk();
    $this->actingAs($admin)->patch(route('businesses.toggle', $business))->assertRedirect();

    expect($business->fresh()->is_active)->toBeTrue();
});

it('promotes an existing account without touching its password', function () {
    $existing = User::factory()->create(['email' => 'operator@example.com', 'password' => 'an-old-password']);
    $hash = $existing->password;

    $this->artisan('nobat:admin:create', ['--email' => 'operator@example.com', '--no-interaction' => true])
        ->expectsOutputToContain('is now a super admin')
        ->expectsOutputToContain('unchanged, the account already existed')
        ->doesntExpectOutputToContain('shown only once')
        ->assertSuccessful();

    $existing->refresh();

    expect($existing->password)->toBe($hash)
        ->and($existing->isSuperAdmin())->toBeTrue();
});

it('leaves an existing super admin alone', function () {
    $admin = User::factory()->create(['email' => 'operator@example.com']);
    $admin->assignRole(User::ROLE_SUPER_ADMIN);
    $hash = $admin->password;

    $this->artisan('nobat:admin:create', ['--email' => 'operator@example.com', '--no-interaction' => true])
        ->expectsOutputToContain('already a super admin')
        ->assertSuccessful();

    expect(User::query()->count())->toBe(1)
        ->and($admin->fresh()->password)->toBe($hash);
});

it('creates nothing when the input is invalid', function (array $options, string $message) {
    $this->artisan('nobat:admin:create', $options + ['--no-interaction' => true])
        ->expectsOutputToContain($message)
        ->assertFailed();

    expect(User::query()->count())->toBe(0);
})->with([
    'no e-mail' => [['--name' => 'Platform Operator'], 'The email address field is required.'],
    'a malformed e-mail' => [['--email' => 'not-an-email', '--name' => 'Platform Operator'], 'The email address field must be a valid email address.'],
    'no name for a new account' => [['--email' => 'operator@example.com'], 'The name field is required.'],
]);

it('asks for whatever is missing on an interactive console', function () {
    $this->artisan('nobat:admin:create')
        ->expectsQuestion('E-mail', 'operator@example.com')
        ->expectsQuestion('Name', 'Platform Operator')
        ->assertSuccessful();

    expect(User::query()->where('email', 'operator@example.com')->firstOrFail()->isSuperAdmin())->toBeTrue();
});
