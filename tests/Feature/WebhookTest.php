<?php

use App\Jobs\DeliverWebhook;
use App\Models\Appointment;
use App\Models\User;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Support\Network\HostResolver;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * Tests never touch real DNS: hosts resolve through a fixed table.
 *
 * @param  array<string, list<string>>  $table
 */
function fakeDns(array $table): void
{
    app()->instance(HostResolver::class, new class($table) implements HostResolver
    {
        public function __construct(private array $table) {}

        public function resolve(string $host): array
        {
            return $this->table[$host] ?? [];
        }
    });
}

beforeEach(fn () => fakeDns(['hooks.example.test' => ['93.184.216.34']]));

function webhookEndpointFor(int $businessId, array $events, array $attributes = []): WebhookEndpoint
{
    return WebhookEndpoint::query()->create([
        'business_id' => $businessId,
        'url' => 'https://hooks.example.test/nobat',
        'secret' => 'whsec_test_'.bin2hex(random_bytes(12)),
        'events' => $events,
        ...$attributes,
    ]);
}

it('registers an endpoint, reveals the signing secret once and scopes it to the business', function () {
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $response = $this->actingAs($manager)->post(route('webhooks.store'), [
        'url' => 'https://hooks.example.test/nobat',
        'events' => [WebhookEndpoint::EVENT_APPOINTMENT_CREATED, WebhookEndpoint::EVENT_PAYMENT_CONFIRMED],
    ]);

    $response->assertRedirect(route('webhooks.index'))
        ->assertSessionHas('webhook_secret');

    $endpoint = WebhookEndpoint::query()->firstOrFail();

    expect($endpoint->business_id)->toBe($business->id)
        ->and($endpoint->is_active)->toBeTrue()
        ->and($endpoint->events)->toBe([WebhookEndpoint::EVENT_APPOINTMENT_CREATED, WebhookEndpoint::EVENT_PAYMENT_CONFIRMED])
        ->and(strlen($endpoint->secret))->toBe(48);

    // the panel shows the page with the secret flashed through the session
    $this->followingRedirects()->get(route('webhooks.index'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('dashboard/Webhooks')
            ->where('endpoints.0.url', 'https://hooks.example.test/nobat')
            ->has('events', 4));
});

it('rejects unknown events and malformed urls', function () {
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)->post(route('webhooks.store'), [
        'url' => 'not-a-url',
        'events' => [WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
    ])->assertSessionHasErrors('url');

    $this->actingAs($manager)->post(route('webhooks.store'), [
        'url' => 'https://hooks.example.test/nobat',
        'events' => ['appointment.deleted'],
    ])->assertSessionHasErrors('events.0');

    expect(WebhookEndpoint::count())->toBe(0);
});

it('fires appointment.created to subscribed endpoints when a guest books', function () {
    $business = $this->makeBusiness();
    $service = $this->serviceOf($business);
    $staff = $this->addStaff($business);
    $date = $this->nextOpenDate();

    webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);
    webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_PAYMENT_CONFIRMED]);

    Queue::fake();

    $this->post(route('bookings.store', $business->slug), $this->validBookingPayload(
        $business,
        $service,
        $this->slotAt($date, '10:00'),
        $staff->id,
    ))->assertRedirect();

    Queue::assertPushed(DeliverWebhook::class, 1);

    // only the endpoint subscribed to appointment.created got a delivery
    $delivery = WebhookDelivery::query()->firstOrFail();

    expect($delivery->event)->toBe(WebhookEndpoint::EVENT_APPOINTMENT_CREATED)
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($delivery->payload['data']['service'])->toBe('خدمت تست')
        ->and($delivery->payload['data']['customer_phone'])->toBe('09121234567')
        ->and($delivery->payload['data']['starts_at'])->not->toBeNull()
        ->and(WebhookDelivery::count())->toBe(1);
});

it('fires appointment.status_changed when the manager updates a status', function () {
    $business = $this->makeBusiness();
    $staff = $this->addStaff($business);
    $service = $this->serviceOf($business);
    $appointment = $this->createAppointment($staff, $service, $this->slotAt($this->nextOpenDate(), '10:00'));

    webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_STATUS_CHANGED]);

    Queue::fake();

    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)
        ->patch(route('appointments.status', $appointment), ['status' => Appointment::STATUS_CONFIRMED])
        ->assertRedirect();

    Queue::assertPushed(DeliverWebhook::class, 1);

    $delivery = WebhookDelivery::query()->firstOrFail();

    expect($delivery->event)->toBe(WebhookEndpoint::EVENT_APPOINTMENT_STATUS_CHANGED)
        ->and($delivery->payload['data']['previous_status'])->toBe(Appointment::STATUS_PENDING)
        ->and($delivery->payload['data']['status'])->toBe(Appointment::STATUS_CONFIRMED);
});

it('delivers a signed payload and records the success', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $delivery = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED,
        'payload' => ['event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED, 'business_id' => $business->id, 'data' => ['code' => 'TEST']],
    ]);

    Http::fake(['hooks.example.test/*' => ['ok' => true]]);

    dispatch_sync(new DeliverWebhook($delivery->refresh()));

    $delivery->refresh();

    Http::assertSent(function (Request $request) use ($endpoint) {
        $body = $request->body();
        preg_match('/t=(\d+),v1=([a-f0-9]+)/', (string) $request->header('X-Nobat-Signature')[0], $matches);

        return $request->url() === $endpoint->url
            && $request->hasHeader('X-Nobat-Event', WebhookEndpoint::EVENT_APPOINTMENT_CREATED)
            && isset($matches[1], $matches[2])
            && hash_equals(hash_hmac('sha256', $matches[1].'.'.$body, $endpoint->secret), $matches[2]);
    });

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCESS)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->response_code)->toBe(200)
        ->and($delivery->delivered_at)->not->toBeNull()
        ->and($delivery->endpoint->failure_count)->toBe(0);
});

it('schedules a retry when the consumer answers with a server error', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $delivery = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_PAYMENT_CONFIRMED,
        'payload' => ['event' => WebhookEndpoint::EVENT_PAYMENT_CONFIRMED],
    ]);

    Http::fake(['hooks.example.test/*' => Http::response(['error' => 'boom'], 500)]);

    dispatch_sync(new DeliverWebhook($delivery->refresh()));

    $delivery->refresh();

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->response_code)->toBe(500)
        ->and($delivery->next_attempt_at)->not->toBeNull()
        ->and($delivery->delivered_at)->toBeNull();
});

it('abandons the delivery and counts a failure after the last attempt', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $delivery = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED,
        'payload' => ['event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
        'attempts' => WebhookDelivery::MAX_ATTEMPTS - 1,
    ]);

    Http::fake(['hooks.example.test/*' => Http::response(['error' => 'boom'], 500)]);

    dispatch_sync(new DeliverWebhook($delivery->refresh()));

    $delivery->refresh();
    $endpoint->refresh();

    expect($delivery->status)->toBe(WebhookDelivery::STATUS_FAILED)
        ->and($delivery->attempts)->toBe(WebhookDelivery::MAX_ATTEMPTS)
        ->and($delivery->next_attempt_at)->toBeNull()
        ->and($endpoint->failure_count)->toBe(1);
});

it('skips delivery entirely when the endpoint is deactivated', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED], ['is_active' => false]);

    $delivery = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED,
        'payload' => ['event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
    ]);

    Http::fake();

    dispatch_sync(new DeliverWebhook($delivery->refresh()));

    Http::assertNothingSent();

    expect($delivery->refresh()->attempts)->toBe(0);
});

it('toggles and deletes an endpoint but never another business one', function () {
    $mine = $this->makeBusiness();
    $mineEndpoint = webhookEndpointFor($mine->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $other = $this->makeBusiness(['name' => 'کسب‌وکار دیگر']);
    $otherEndpoint = webhookEndpointFor($other->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $manager = User::query()->whereKey($mine->owner_id)->firstOrFail();

    $this->actingAs($manager)->patch(route('webhooks.toggle', $mineEndpoint))->assertRedirect();
    expect($mineEndpoint->refresh()->is_active)->toBeFalse();

    $this->actingAs($manager)->delete(route('webhooks.destroy', $mineEndpoint))->assertRedirect();
    expect(WebhookEndpoint::query()->whereKey($mineEndpoint->id)->count())->toBe(0);

    $this->actingAs($manager)->patch(route('webhooks.toggle', $otherEndpoint))->assertNotFound();
    $this->actingAs($manager)->delete(route('webhooks.destroy', $otherEndpoint))->assertNotFound();
    expect(WebhookEndpoint::count())->toBe(1);
});

it('redelivers a failed delivery as a fresh pending row', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $failed = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_PAYMENT_CONFIRMED,
        'payload' => ['event' => WebhookEndpoint::EVENT_PAYMENT_CONFIRMED, 'data' => ['amount' => 250000]],
        'status' => WebhookDelivery::STATUS_FAILED,
        'attempts' => WebhookDelivery::MAX_ATTEMPTS,
    ]);

    Queue::fake();

    $this->actingAs($manager)
        ->post(route('webhooks.redeliver', $failed))
        ->assertRedirect();

    Queue::assertPushed(DeliverWebhook::class, 1);

    $retry = WebhookDelivery::query()->whereKeyNot($failed->id)->firstOrFail();

    expect($retry->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($retry->event)->toBe(WebhookEndpoint::EVENT_PAYMENT_CONFIRMED)
        ->and($retry->payload['data']['amount'])->toBe(250000)
        ->and($retry->webhook_endpoint_id)->toBe($endpoint->id);
});

it('refuses to register endpoints that point at internal or non-https targets', function (string $url, string $message) {
    fakeDns([
        'hooks.example.test' => ['93.184.216.34'],
        'metadata.attacker.test' => ['169.254.169.254'],
        'rebind.attacker.test' => ['93.184.216.34', '10.0.0.5'],
        'v6.attacker.test' => ['::ffff:127.0.0.1'],
    ]);
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();

    $this->actingAs($manager)->post(route('webhooks.store'), [
        'url' => $url,
        'events' => [WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
    ])->assertSessionHasErrors(['url' => __($message)]);

    expect(WebhookEndpoint::count())->toBe(0);
})->with([
    'plain http' => ['http://hooks.example.test/nobat', 'webhooks.url_not_https'],
    'loopback literal' => ['https://127.0.0.1/hook', 'webhooks.url_blocked_address'],
    'ipv6 loopback' => ['https://[::1]/hook', 'webhooks.url_blocked_address'],
    'cloud metadata via dns' => ['https://metadata.attacker.test/latest', 'webhooks.url_blocked_address'],
    'one private record among public ones' => ['https://rebind.attacker.test/hook', 'webhooks.url_blocked_address'],
    'ipv4-mapped ipv6' => ['https://v6.attacker.test/hook', 'webhooks.url_blocked_address'],
    'embedded credentials' => ['https://user:pass@hooks.example.test/hook', 'webhooks.url_malformed'],
    'unresolvable host' => ['https://nowhere.example.test/hook', 'webhooks.url_unresolvable'],
]);

it('never sends a delivery once the endpoint host starts resolving to a private address', function () {
    $business = $this->makeBusiness();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);
    $delivery = WebhookDelivery::query()->create([
        'webhook_endpoint_id' => $endpoint->id,
        'event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED,
        'payload' => ['event' => WebhookEndpoint::EVENT_APPOINTMENT_CREATED],
    ]);

    // DNS rebinding: public at registration, internal at delivery time.
    fakeDns(['hooks.example.test' => ['192.168.1.10']]);
    Http::fake();

    dispatch_sync(new DeliverWebhook($delivery->refresh()));

    Http::assertNothingSent();

    expect($delivery->refresh()->status)->toBe(WebhookDelivery::STATUS_PENDING)
        ->and($delivery->attempts)->toBe(1)
        ->and($delivery->last_error)->toContain('non-public address');
});

it('queues a signed test ping for an active endpoint of the manager', function () {
    $business = $this->makeBusiness();
    $manager = User::query()->whereKey($business->owner_id)->firstOrFail();
    $endpoint = webhookEndpointFor($business->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);
    Http::fake(['hooks.example.test/*' => ['ok' => true]]);

    $this->actingAs($manager)
        ->post(route('webhooks.ping', $endpoint))
        ->assertRedirect()
        ->assertSessionHas('success', __('webhooks.ping_queued'));

    $delivery = WebhookDelivery::query()->sole();

    expect($delivery->event)->toBe(WebhookEndpoint::EVENT_PING)
        ->and($delivery->payload['data']['endpoint_id'])->toBe($endpoint->id)
        ->and($delivery->status)->toBe(WebhookDelivery::STATUS_SUCCESS);

    Http::assertSent(fn (Request $request) => $request->hasHeader('X-Nobat-Event', WebhookEndpoint::EVENT_PING)
        && str_starts_with((string) $request->header('X-Nobat-Signature')[0], 't='));
});

it('refuses to ping inactive endpoints or endpoints of another business', function () {
    $mine = $this->makeBusiness();
    $other = $this->makeBusiness();
    $manager = User::query()->whereKey($mine->owner_id)->firstOrFail();
    $inactive = webhookEndpointFor($mine->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED], ['is_active' => false]);
    $foreign = webhookEndpointFor($other->id, [WebhookEndpoint::EVENT_APPOINTMENT_CREATED]);

    $this->actingAs($manager)->post(route('webhooks.ping', $inactive))->assertSessionHas('error', __('webhooks.ping_inactive'));
    $this->actingAs($manager)->post(route('webhooks.ping', $foreign))->assertNotFound();

    expect(WebhookDelivery::count())->toBe(0)
        ->and(WebhookEndpoint::EVENTS)->not->toContain(WebhookEndpoint::EVENT_PING);
});
