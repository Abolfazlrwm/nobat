<?php

use App\Models\Business;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Spatie\Permission\Models\Role;

it('provisions roles without demo users or bookings on a non-demo deployment', function () {
    $this->app->detectEnvironment(fn () => 'production');
    config(['nobat.demo' => false]);

    app(DatabaseSeeder::class)->setContainer(app())->__invoke();

    expect(Role::where('name', User::ROLE_SUPER_ADMIN)->exists())->toBeTrue()
        ->and(User::count())->toBe(0)
        ->and(Business::count())->toBe(0);
});
