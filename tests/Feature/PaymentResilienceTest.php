<?php

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookDelivery;
use App\Models\WebhookEndpoint;
use App\Services\Payment\LogPaymentGateway;
use App\Services\Payment\PaymentManager;
use App\Services\Payment\PaymentService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

/**
 * A gateway whose verify can run a hook mid-flight, to replay what happens
 * when the gateway's repeat callback lands while the first verify is slow.
 */
class ReentrantVerifyGateway extends LogPaymentGateway
{
    public static ?Closure $duringVerify = null;

    public function verify(Payment $payment): array
    {
        if (self::$duringVerify !== null) {
            $hook = self::$duringVerify;
            self::$duringVerify = null;
            $hook($payment);
        }

        return parent::verify($payment);
    }
}

it('confirms a payment exactly once when a repeat callback overtakes a slow verify', function () {
    [$business, $service, $staff, $appointment, $payment] = $this->paidBookingWorld();
    $payment->forceFill(['authority' => 'A-race', 'status' => Payment::STATUS_AUTHORIZED])->save();
    WebhookEndpoint::query()->create([
        'business_id' => $business->id,
        'url' => 'https://hooks.example.test/nobat',
        'secret' => 'whsec_test',
        'events' => [WebhookEndpoint::EVENT_PAYMENT_CONFIRMED],
    ]);
    Queue::fake();
    app(PaymentManager::class)->extend('reentrant', ReentrantVerifyGateway::class);
    config(['nobat.payment.driver' => 'reentrant']);

    ReentrantVerifyGateway::$duringVerify = function () use ($payment): void {
        // The first verify outlived its lock; the gateway retries the callback.
        Cache::lock('payments:verify:'.$payment->id)->forceRelease();
        app(PaymentService::class)->handleCallback('A-race', true);
    };

    $outcome = app(PaymentService::class)->handleCallback('A-race', true);

    expect($outcome['outcome'])->toBe('already_settled')
        ->and($payment->fresh()->status)->toBe(Payment::STATUS_PAID)
        ->and($appointment->fresh()->status)->toBe(Appointment::STATUS_CONFIRMED)
        ->and(Refund::count())->toBe(0)
        ->and(WebhookDelivery::query()->where('event', WebhookEndpoint::EVENT_PAYMENT_CONFIRMED)->count())->toBe(1);
});

it('sends the customer back to the tracking page when the gateway is down', function () {
    [$business, $service, $staff, $appointment] = $this->paidBookingWorld();
    config([
        'nobat.payment.driver' => 'zarinpal',
        'nobat.payment.gateways.zarinpal.merchant_id' => '00000000-0000-0000-0000-000000000000',
        'nobat.payment.gateways.zarinpal.sandbox' => true,
        'nobat.payment.gateways.zarinpal.retries' => 0,
    ]);
    Http::fake(['sandbox.zarinpal.com/*' => Http::response('upstream unavailable', 503)]);

    $this->get(route('payments.initiate', $appointment->code))
        ->assertRedirect(route('bookings.show', $appointment->code))
        ->assertSessionHas('error', __('payments.gateway_unavailable'));

    expect($appointment->fresh()->status)->toBe(Appointment::STATUS_PENDING_PAYMENT)
        ->and(Payment::query()->where('status', Payment::STATUS_AUTHORIZED)->exists())->toBeFalse();
});
