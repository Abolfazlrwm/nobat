<?php

namespace App\Support\Network;

/**
 * An outbound URL whose host resolved exclusively to public addresses.
 * The address is pinned into the HTTP client so a second DNS lookup cannot
 * swap in a private target between the check and the connection.
 */
final class VettedUrl
{
    /**
     * @param  list<string>  $addresses
     */
    public function __construct(
        public readonly string $url,
        public readonly string $host,
        public readonly int $port,
        public readonly array $addresses,
    ) {}

    /**
     * Guzzle/cURL options: pin the vetted address, never follow redirects.
     *
     * @return array<string, mixed>
     */
    public function clientOptions(): array
    {
        $address = $this->addresses[0];
        $pinned = str_contains($address, ':') ? '['.$address.']' : $address;

        return [
            'allow_redirects' => false,
            'curl' => [CURLOPT_RESOLVE => ["{$this->host}:{$this->port}:{$pinned}"]],
        ];
    }
}
