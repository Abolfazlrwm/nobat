<?php

use App\Models\User;
use App\Models\WebhookEndpoint;
use App\Support\Network\HostResolver;
use Illuminate\Support\Facades\Cache;

it('runs the full preflight and exits green on a healthy install', function () {
    Cache::put('nobat:health:scheduler-heartbeat', now()->timestamp, 300);

    $this->artisan('nobat:doctor')->assertSuccessful();
});

it('names every check in its report table', function () {
    $this->artisan('nobat:doctor')->assertSuccessful()
        ->expectsOutputToContain('database')
        ->expectsOutputToContain('storage')
        ->expectsOutputToContain('cache')
        ->expectsOutputToContain('queue')
        ->expectsOutputToContain('sms driver')
        ->expectsOutputToContain('payment driver')
        ->expectsOutputToContain('APP_KEY');
});

it('warns about active webhook endpoints the destination policy would block', function () {
    app()->instance(HostResolver::class, new class implements HostResolver
    {
        public function resolve(string $host): array
        {
            return ['hooks.example.test' => ['93.184.216.34'], 'intranet.example.test' => ['10.0.0.8']][$host] ?? [];
        }
    });
    $business = $this->makeBusiness();
    $legacy = [];
    foreach (['http://hooks.example.test/in', 'https://intranet.example.test/in', 'https://hooks.example.test/in'] as $url) {
        $legacy[] = WebhookEndpoint::query()->create(['business_id' => $business->id, 'url' => $url, 'secret' => 's', 'events' => ['appointment.created']]);
    }

    $this->artisan('nobat:doctor')
        ->expectsOutputToContain("#{$legacy[0]->id} (not_https), #{$legacy[1]->id} (blocked_address)")
        ->assertSuccessful();
});

it('warns while no super admin exists to activate businesses', function () {
    $this->artisan('nobat:doctor')
        ->expectsOutputToContain('none yet; run php artisan nobat:admin:create')
        ->assertSuccessful();
});

it('reports the super admins once there is one', function () {
    $admin = User::factory()->create();
    $admin->assignRole(User::ROLE_SUPER_ADMIN);

    $this->artisan('nobat:doctor')
        ->expectsOutputToContain('1 account(s)')
        ->assertSuccessful();
});

it('warns when several businesses take live payments into one merchant', function () {
    config([
        'nobat.payment.driver' => 'zarinpal',
        'nobat.payment.gateways.zarinpal.sandbox' => false,
        'nobat.payment.gateways.zarinpal.merchant_id' => '11111111-2222-3333-4444-555555555555',
    ]);
    $this->makeBusiness(['payment_required' => true]);
    $this->makeBusiness(['payment_required' => true]);

    $this->artisan('nobat:doctor')
        ->expectsOutputToContain('2 businesses take live payments into one ZarinPal merchant');
});

it('accepts one business taking live payments per installation', function () {
    config([
        'nobat.payment.driver' => 'zarinpal',
        'nobat.payment.gateways.zarinpal.sandbox' => false,
        'nobat.payment.gateways.zarinpal.merchant_id' => '11111111-2222-3333-4444-555555555555',
    ]);
    $this->makeBusiness(['payment_required' => true]);
    $this->makeBusiness(['payment_required' => false]);

    $this->artisan('nobat:doctor')
        ->expectsOutputToContain('at most one business takes live payments here');
});

it('ignores paying businesses while the gateway is not live', function () {
    $this->makeBusiness(['payment_required' => true]);
    $this->makeBusiness(['payment_required' => true]);

    $this->artisan('nobat:doctor')
        ->expectsOutputToContain('no live gateway (log driver or sandbox)');
});
