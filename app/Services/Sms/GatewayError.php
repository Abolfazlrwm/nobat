<?php

namespace App\Services\Sms;

use App\Support\Phone;

/**
 * Gateway error text made safe for exceptions, logs and failed_jobs.
 *
 * Kavenegar carries its API key in the URL path and Guzzle appends the full
 * request URL to transport errors, so every URL is dropped, every secret is
 * blanked and every recipient number is masked before the text goes on.
 */
final class GatewayError
{
    /**
     * @param  list<string>  $secrets  values that must never appear, such as API keys
     * @param  list<string>  $phones  recipient numbers, kept only in masked form
     */
    public static function clean(string $message, array $secrets = [], array $phones = []): string
    {
        $message = (string) preg_replace('~https?://\S+~i', '[url]', $message);

        foreach ($secrets as $secret) {
            if ($secret !== '') {
                $message = str_replace($secret, '[redacted]', $message);
            }
        }

        foreach ($phones as $phone) {
            if ($phone !== '') {
                $message = str_replace($phone, Phone::mask($phone), $message);
            }
        }

        return $message;
    }
}
