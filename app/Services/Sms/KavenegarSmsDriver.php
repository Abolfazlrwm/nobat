<?php

namespace App\Services\Sms;

use App\Services\Sms\Contracts\SmsDriver;
use App\Support\Phone;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Kavenegar (https://kavenegar.com) gateway driver.
 *
 * Credentials live in config/services.php and are read from the
 * environment:
 *
 *     KAVENEGAR_API_KEY=...   # panel -> API access
 *     KAVENEGAR_SENDER=...    # optional dedicated line number
 *
 * Activate with NOBAT_SMS_DRIVER=kavenegar. Transient HTTP failures are
 * retried twice; a rejected or unconfigured gateway fails loudly so the
 * queued job can retry with its own backoff schedule.
 *
 * Kavenegar puts the API key in the URL path. The recipient and the text
 * therefore travel in a POST body, never in the URL, and no error leaves
 * this class without going through GatewayError: not the key, not the full
 * number, not a URL.
 */
class KavenegarSmsDriver implements SmsDriver
{
    private const ENDPOINT = 'https://api.kavenegar.com/v1/%s/sms/send.json';

    public function send(string $phone, string $message): void
    {
        $key = trim((string) config('services.kavenegar.key'));

        if ($key === '') {
            throw new RuntimeException('KAVENEGAR_API_KEY is not configured.');
        }

        $payload = array_filter([
            'receptor' => $phone,
            'message' => $message,
            'sender' => trim((string) config('services.kavenegar.sender')),
        ]);

        try {
            $response = Http::asForm()
                ->timeout(10)
                ->retry(2, 500, throw: false)
                ->post(sprintf(self::ENDPOINT, $key), $payload);
        } catch (ConnectionException $exception) {
            // Not chained as the previous exception: its message holds the URL.
            throw new RuntimeException('Kavenegar gateway is unreachable: '.GatewayError::clean($exception->getMessage(), [$key], [$phone]));
        }

        $status = (int) $response->json('return.status', 0);

        if ($response->failed() || $status !== 200) {
            throw new RuntimeException(sprintf(
                'Kavenegar rejected the message (status %s): %s',
                $status !== 0 ? (string) $status : 'HTTP '.$response->status(),
                GatewayError::clean($this->reason($response), [$key], [$phone]),
            ));
        }

        Log::info('SMS dispatched via Kavenegar', [
            'to' => Phone::mask($phone),
            'message_id' => $response->json('entries.0.messageid'),
        ]);
    }

    private function reason(Response $response): string
    {
        $reason = $response->json('return.message');

        return is_string($reason) && $reason !== '' ? $reason : 'no details returned';
    }
}
