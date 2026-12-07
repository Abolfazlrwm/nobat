<?php

namespace App\Support\Network;

/**
 * Resolves a host name to the IP addresses an outbound request would reach.
 * Extracted behind an interface so the SSRF guard can be tested without DNS.
 */
interface HostResolver
{
    /**
     * @return list<string> IPv4 and IPv6 addresses, in textual form
     */
    public function resolve(string $host): array;
}
