<?php

namespace App\Support\Network;

/**
 * Server-side request forgery guard for URLs supplied by tenants.
 *
 * A business manager chooses where webhooks are delivered. Without this
 * guard that choice is a request the server makes on the manager's behalf:
 * to cloud metadata (169.254.169.254), to loopback services, or to the
 * private network the application runs in. Only HTTPS URLs whose host
 * resolves exclusively to globally routable addresses are accepted.
 */
final class OutboundUrlGuard
{
    /**
     * Special-purpose ranges (IANA IPv4/IPv6 special registries) that must
     * never be the destination of a tenant-controlled request. Transition
     * prefixes that embed IPv4 (mapped, NAT64, 6to4, Teredo) are blocked as a
     * whole: they can smuggle a private IPv4 target inside an AAAA record.
     */
    private const BLOCKED_RANGES = [
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16',
        '172.16.0.0/12', '192.0.0.0/24', '192.0.2.0/24', '192.88.99.0/24', '192.168.0.0/16',
        '198.18.0.0/15', '198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        '::/128', '::1/128', '::ffff:0:0/96', '64:ff9b::/96', '64:ff9b:1::/48', '100::/64',
        '2001::/32', '2001:db8::/32', '2002::/16', 'fc00::/7', 'fe80::/10', 'fec0::/10', 'ff00::/8',
    ];

    public function __construct(private readonly HostResolver $resolver) {}

    /**
     * @throws UnsafeOutboundUrl
     */
    public function vet(string $url): VettedUrl
    {
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['scheme'], $parts['host'])) {
            throw new UnsafeOutboundUrl(UnsafeOutboundUrl::MALFORMED, 'URL is not absolute.');
        }

        if (strtolower($parts['scheme']) !== 'https') {
            throw new UnsafeOutboundUrl(UnsafeOutboundUrl::NOT_HTTPS, 'Only https URLs are allowed.');
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new UnsafeOutboundUrl(UnsafeOutboundUrl::MALFORMED, 'Credentials in URLs are not allowed.');
        }

        $host = rtrim(strtolower(trim($parts['host'], '[]')), '.');

        if ($host === '') {
            throw new UnsafeOutboundUrl(UnsafeOutboundUrl::MALFORMED, 'URL has no host.');
        }

        $addresses = filter_var($host, FILTER_VALIDATE_IP) !== false
            ? [$host]
            : $this->resolver->resolve($host);

        if ($addresses === []) {
            throw new UnsafeOutboundUrl(UnsafeOutboundUrl::UNRESOLVABLE, "Host {$host} does not resolve.");
        }

        foreach ($addresses as $address) {
            if (! self::isPublicAddress($address)) {
                throw new UnsafeOutboundUrl(UnsafeOutboundUrl::BLOCKED_ADDRESS, "Host {$host} resolves to a non-public address.");
            }
        }

        return new VettedUrl($url, $host, (int) ($parts['port'] ?? 443), $addresses);
    }

    public static function isPublicAddress(string $address): bool
    {
        $packed = @inet_pton($address);

        if ($packed === false) {
            return false;
        }

        foreach (self::BLOCKED_RANGES as $range) {
            if (self::inRange($packed, $range)) {
                return false;
            }
        }

        return true;
    }

    private static function inRange(string $packed, string $cidr): bool
    {
        [$network, $bits] = explode('/', $cidr);
        $networkPacked = (string) inet_pton($network);

        if (strlen($networkPacked) !== strlen($packed)) {
            return false;
        }

        $bits = (int) $bits;
        $wholeBytes = intdiv($bits, 8);

        if (strncmp($packed, $networkPacked, $wholeBytes) !== 0) {
            return false;
        }

        $remainder = $bits % 8;

        if ($remainder === 0) {
            return true;
        }

        $mask = (0xFF << (8 - $remainder)) & 0xFF;

        return (ord($packed[$wholeBytes]) & $mask) === (ord($networkPacked[$wholeBytes]) & $mask);
    }
}
