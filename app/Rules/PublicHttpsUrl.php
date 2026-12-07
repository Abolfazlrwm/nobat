<?php

namespace App\Rules;

use App\Support\Network\OutboundUrlGuard;
use App\Support\Network\UnsafeOutboundUrl;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Accepts only HTTPS URLs that resolve to public addresses (SSRF guard).
 */
final class PublicHttpsUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        try {
            app(OutboundUrlGuard::class)->vet((string) $value);
        } catch (UnsafeOutboundUrl $exception) {
            $fail(__('webhooks.url_'.$exception->reason));
        }
    }
}
