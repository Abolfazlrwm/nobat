<?php

namespace App\Support\Network;

final class SystemHostResolver implements HostResolver
{
    public function resolve(string $host): array
    {
        $addresses = [];

        // A and AAAA from DNS, plus the system resolver (hosts file) for A.
        // Every candidate is vetted, so the union is the conservative choice.
        foreach (@dns_get_record($host, DNS_A | DNS_AAAA) ?: [] as $record) {
            $address = $record['ip'] ?? $record['ipv6'] ?? null;

            if (is_string($address)) {
                $addresses[] = $address;
            }
        }

        foreach (@gethostbynamel($host) ?: [] as $address) {
            $addresses[] = $address;
        }

        return array_values(array_unique($addresses));
    }
}
