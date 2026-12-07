<?php

use App\Support\Network\HostResolver;
use App\Support\Network\OutboundUrlGuard;
use App\Support\Network\UnsafeOutboundUrl;

function guardResolving(array $addresses): OutboundUrlGuard
{
    return new OutboundUrlGuard(new class($addresses) implements HostResolver
    {
        public function __construct(private array $addresses) {}

        public function resolve(string $host): array
        {
            return $this->addresses;
        }
    });
}

it('classifies special-purpose addresses as non-public', function (string $address) {
    expect(OutboundUrlGuard::isPublicAddress($address))->toBeFalse();
})->with([
    '0.0.0.0', '10.1.2.3', '100.64.0.1', '127.0.0.1', '169.254.169.254', '172.16.0.1', '172.31.255.255',
    '192.168.0.1', '198.18.0.1', '224.0.0.1', '255.255.255.255', '::', '::1', '::ffff:10.0.0.1',
    '64:ff9b::a00:1', '2002:a00:1::', 'fc00::1', 'fd12:3456::1', 'fe80::1', 'ff02::1', 'not-an-ip',
]);

it('accepts globally routable addresses', function (string $address) {
    expect(OutboundUrlGuard::isPublicAddress($address))->toBeTrue();
})->with(['93.184.216.34', '172.15.255.255', '172.32.0.1', '8.8.8.8', '2606:4700:4700::1111']);

it('pins the vetted address and disables redirects', function () {
    $vetted = guardResolving(['2606:4700:4700::1111'])->vet('https://Hooks.Example.TEST.:8443/in');

    expect($vetted->host)->toBe('hooks.example.test')
        ->and($vetted->port)->toBe(8443)
        ->and($vetted->clientOptions())->toBe([
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ['hooks.example.test:8443:[2606:4700:4700::1111]']],
        ]);
});

it('rejects a host when any resolved address is private', function () {
    guardResolving(['93.184.216.34', '10.0.0.7'])->vet('https://hooks.example.test');
})->throws(UnsafeOutboundUrl::class, 'non-public address');
