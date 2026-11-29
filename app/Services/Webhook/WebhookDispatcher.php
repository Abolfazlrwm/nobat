<?php

namespace App\Services\Webhook;

use App\Jobs\DeliverWebhook;
use App\Models\Appointment;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use Carbon\CarbonImmutable;

/**
 * Fan-out point for outgoing webhooks: every business endpoint subscribed
 * to the event gets its own pending delivery row and its own queued job,
 * so one slow consumer never blocks or fails another.
 */
class WebhookDispatcher
{
    /**
     * @param  int  $businessId  the business the event belongs to
     * @param  array<string, mixed>  $data  event-specific payload body
     */
    public function dispatch(string $event, int $businessId, array $data): void
    {
        WebhookEndpoint::query()
            ->where('business_id', $businessId)
            ->active()
            ->get()
            ->filter(fn (WebhookEndpoint $endpoint): bool => $endpoint->subscribesTo($event))
            ->each(function (WebhookEndpoint $endpoint) use ($event, $data, $businessId): void {
                $delivery = WebhookDelivery::query()->create([
                    'webhook_endpoint_id' => $endpoint->id,
                    'event' => $event,
                    'payload' => [
                        'event' => $event,
                        'business_id' => $businessId,
                        'data' => $data,
                    ],
                ]);

                DeliverWebhook::dispatch($delivery)->afterCommit();
            });
    }

    /**
     * Appointment payload shared by every appointment-flavoured event.
     * Relations are read through plain lazy loading on purpose: a partial
     * loadMissing() select would replace the caller's loaded relations
     * with half-built models (e.g. a service without price) and corrupt
     * whatever the caller does next.
     *
     * @return array<string, mixed>
     */
    public static function appointmentData(Appointment $appointment): array
    {
        return [
            'code' => $appointment->code,
            'business_slug' => $appointment->business->slug,
            'service' => $appointment->service?->name,
            'staff' => $appointment->staff?->name,
            'starts_at' => CarbonImmutable::parse($appointment->starts_at)->toISOString(),
            'status' => $appointment->status,
            'customer_name' => $appointment->customer_name,
            'customer_phone' => $appointment->customer_phone,
        ];
    }
}
