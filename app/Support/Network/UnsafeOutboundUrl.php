<?php

namespace App\Support\Network;

use RuntimeException;

final class UnsafeOutboundUrl extends RuntimeException
{
    public const NOT_HTTPS = 'not_https';

    public const MALFORMED = 'malformed';

    public const UNRESOLVABLE = 'unresolvable';

    public const BLOCKED_ADDRESS = 'blocked_address';

    public function __construct(public readonly string $reason, string $detail)
    {
        parent::__construct($detail);
    }
}
