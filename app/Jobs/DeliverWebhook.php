<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Network\OutboundUrlGuard;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Delivers one webhook delivery row: POST the JSON payload signed with the
 * endpoint's secret (Stripe-style `t=<ts>,v1=<hmac>` header), then either
 * record success or schedule the next retry through the delivery row's
 * own attempt counter — so the behaviour is fully visible in the panel
 * and re-runnable by hand, not hidden in queue internals.
 */
class DeliverWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $timeout = 30;

    public function __construct(public WebhookDelivery $delivery) {}

    public function handle(OutboundUrlGuard $guard): void
    {
        /** @var WebhookEndpoint $endpoint */
        $endpoint = $this->delivery->endpoint()->firstOrFail();

        if (! $endpoint->is_active) {
            return;
        }

        $attempt = $this->delivery->attempts + 1;
        $body = (string) json_encode($this->delivery->payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $timestamp = (string) time();
        $signature = 't='.$timestamp.',v1='.hash_hmac('sha256', $timestamp.'.'.$body, $endpoint->secret);

        try {
            // Re-vet on every attempt: the endpoint's DNS may have changed since
            // registration (rebinding). The vetted address is pinned and redirects
            // are refused, so the request can only reach what was checked.
            $target = $guard->vet($endpoint->url);

            $response = Http::timeout(15)
                ->withOptions($target->clientOptions())
                ->withHeaders([
                    'Content-Type' => 'application/json',
                    'X-Nobat-Event' => $this->delivery->event,
                    'X-Nobat-Delivery' => (string) $this->delivery->id,
                    'X-Nobat-Signature' => $signature,
                ])
                ->send('POST', $target->url, ['body' => $body]);

            $this->delivery->forceFill([
                'attempts' => $attempt,
                'response_code' => $response->status(),
                'last_error' => $response->successful() ? null : 'HTTP '.$response->status(),
            ])->save();

            if ($response->successful()) {
                $this->delivery->forceFill([
                    'status' => WebhookDelivery::STATUS_SUCCESS,
                    'delivered_at' => now(),
                    'next_attempt_at' => null,
                ])->save();

                $endpoint->forceFill(['failure_count' => 0])->save();

                return;
            }
        } catch (Throwable $e) {
            $this->delivery->forceFill([
                'attempts' => $attempt,
                'last_error' => mb_substr($e->getMessage(), 0, 480),
            ])->save();
        }

        if ($attempt >= WebhookDelivery::MAX_ATTEMPTS) {
            $this->delivery->forceFill([
                'status' => WebhookDelivery::STATUS_FAILED,
                'next_attempt_at' => null,
            ])->save();

            $endpoint->increment('failure_count');

            Log::warning('Webhook delivery abandoned', [
                'delivery_id' => $this->delivery->id,
                'endpoint_id' => $endpoint->id,
                'event' => $this->delivery->event,
                'attempts' => $attempt,
            ]);

            return;
        }

        $delays = WebhookDelivery::BACKOFF;
        $delay = $delays[min($attempt, count($delays)) - 1];
        $this->delivery->forceFill([
            'next_attempt_at' => now()->addSeconds($delay),
        ])->save();

        if ($this->job !== null) {
            $this->release($delay);
        }
    }
}
