<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Jobs\DeliverWebhook;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Rules\PublicHttpsUrl;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

class WebhookController extends Controller
{
    use ResolvesManagedBusiness;

    public function index(Request $request): Response
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        $endpoints = $business->webhookEndpoints()
            ->orderByDesc('created_at')
            ->get()
            ->map(fn (WebhookEndpoint $endpoint): array => [
                'id' => $endpoint->id,
                'url' => $endpoint->url,
                'events' => $endpoint->events,
                'is_active' => $endpoint->is_active,
                'failure_count' => $endpoint->failure_count,
                'created_at' => $endpoint->created_at?->toISOString(),
            ]);

        // The log is business-wide (across endpoints) so the manager sees
        // the whole delivery story in one place, newest first.
        $deliveries = WebhookDelivery::query()
            ->whereHas('endpoint', fn ($query) => $query->where('business_id', $business->id))
            ->with('endpoint:id,url')
            ->orderByDesc('created_at')
            ->limit(25)
            ->get()
            ->map(fn (WebhookDelivery $delivery): array => [
                'id' => $delivery->id,
                'event' => $delivery->event,
                'url' => $delivery->endpoint->url,
                'status' => $delivery->status,
                'attempts' => $delivery->attempts,
                'response_code' => $delivery->response_code,
                'last_error' => $delivery->last_error,
                'next_attempt_at' => $delivery->next_attempt_at === null ? null : CarbonImmutable::parse($delivery->next_attempt_at)->toISOString(),
                'delivered_at' => $delivery->delivered_at === null ? null : CarbonImmutable::parse($delivery->delivered_at)->toISOString(),
                'created_at' => $delivery->created_at?->toISOString(),
            ]);

        return Inertia::render('dashboard/Webhooks', [
            'endpoints' => $endpoints,
            'deliveries' => $deliveries,
            'events' => WebhookEndpoint::EVENTS,
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        $data = $request->validate([
            'url' => ['required', 'url', 'max:2048', 'bail', new PublicHttpsUrl],
            'events' => ['required', 'array', 'min:1'],
            'events.*' => ['required', 'string', Rule::in(WebhookEndpoint::EVENTS)],
        ]);

        $endpoint = $business->webhookEndpoints()->create([
            'url' => $data['url'],
            // The signing secret is stored server-side so deliveries can be
            // signed and re-signed on manual redelivery; it is revealed to
            // the manager exactly once, right after creation.
            'secret' => Str::random(48),
            'events' => $data['events'],
        ]);

        return redirect()
            ->route('webhooks.index')
            ->with('webhook_secret', ['id' => $endpoint->id, 'secret' => $endpoint->secret]);
    }

    public function toggle(Request $request, WebhookEndpoint $webhookEndpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhookEndpoint);

        $webhookEndpoint->forceFill(['is_active' => ! $webhookEndpoint->is_active])->save();

        return redirect()->route('webhooks.index');
    }

    public function destroy(Request $request, WebhookEndpoint $webhookEndpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhookEndpoint);

        $webhookEndpoint->delete();

        return redirect()->route('webhooks.index');
    }

    /**
     * Send a signed test event to one endpoint, so an integrator can verify
     * reachability and signature checking without waiting for a real booking.
     * It goes through the normal delivery pipeline and appears in the log.
     */
    public function ping(Request $request, WebhookEndpoint $webhookEndpoint): RedirectResponse
    {
        $this->authorizeEndpoint($request, $webhookEndpoint);

        if (! $webhookEndpoint->is_active) {
            return back()->with('error', __('webhooks.ping_inactive'));
        }

        $delivery = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $webhookEndpoint->id,
            'event' => WebhookEndpoint::EVENT_PING,
            'payload' => [
                'event' => WebhookEndpoint::EVENT_PING,
                'business_id' => $webhookEndpoint->business_id,
                'data' => [
                    'endpoint_id' => $webhookEndpoint->id,
                    'sent_at' => now()->toISOString(),
                ],
            ],
        ]);

        DeliverWebhook::dispatch($delivery)->afterCommit();

        return back()->with('success', __('webhooks.ping_queued'));
    }

    /**
     * Re-run a failed delivery by hand: a fresh pending row copies the
     * original event and payload, so the attempt history stays intact.
     */
    public function redeliver(Request $request, WebhookDelivery $webhookDelivery): RedirectResponse
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        abort_unless($webhookDelivery->endpoint->business_id === $business->id, 404);

        $retry = WebhookDelivery::query()->create([
            'webhook_endpoint_id' => $webhookDelivery->webhook_endpoint_id,
            'event' => $webhookDelivery->event,
            'payload' => $webhookDelivery->payload,
        ]);

        DeliverWebhook::dispatch($retry)->afterCommit();

        return redirect()->route('webhooks.index');
    }

    private function authorizeEndpoint(Request $request, WebhookEndpoint $endpoint): void
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        abort_unless($endpoint->business_id === $business->id, 404);
    }
}
