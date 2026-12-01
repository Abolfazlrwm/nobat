<?php

namespace App\Services\Sms;

use App\Services\Sms\Contracts\SmsDriver;
use Illuminate\Support\Facades\Log;

/**
 * Writes messages to the application log instead of a real gateway.
 * Perfect for local development and CI pipelines.
 */
class LogSmsDriver implements SmsDriver
{
    public function send(string $phone, string $message): void
    {
        // Keep the number usable for debugging without shipping the full
        // address into log aggregators: 0912****345.
        $masked = strlen($phone) > 7
            ? substr($phone, 0, 4).'****'.substr($phone, -3)
            : $phone;

        Log::info('SMS sent', ['to' => $masked, 'message' => $message]);
    }
}
