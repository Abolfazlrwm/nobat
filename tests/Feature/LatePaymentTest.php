<?php

use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Refund;
use App\Services\Payment\Contracts\PaymentGateway;
use App\Services\Payment\PaymentManager;

// The three situations every payment change is tested against: a repeated
// callback, a failed payment and an expired payment window. Here they meet
// a gateway that behaves like live ZarinPal: it verifies a payment, but a
// settled payment can only be refunded from the merchant panel.

/**
 * Switches to a gateway that verifies every payment and refuses refunds,
 * and counts how often it was asked to verify.
 */
function useLiveLikeGateway(): object
{
    $calls = new class
    {
        public int $verify = 0;
    };

    app()->instance('tests.gateway-calls', $calls);

    app(PaymentManager::class)->extend('live-like', get_class(new class implements PaymentGateway
    {
        public function request(Payment $payment, string $description, string $callbackUrl): array
        {
            throw new RuntimeException('not used');
        }

        public function verify(Payment $payment): array
        {
            app('tests.gateway-calls')->verify++;

            return ['verified' => true, 'already_verified' => false, 'ref_id' => 'REF-LIVE', 'card_pan' => '6037********1234', 'error' => null];
        }

        public function refund(Payment $payment, int $amount): array
        {
            throw new RuntimeException('ZarinPal refund of a settled payment must be issued from the merchant panel.');
        }
    }));

    config()->set('nobat.payment.driver', 'live-like');

    return $calls;
}

it('never tells the customer the money is back when a late live payment cannot be refunded', function () {
    useLiveLikeGateway();
    [$business, $service, $staff, $appointment, $payment] = $this->paidBookingWorld();
    $payment->forceFill(['authority' => 'AUTH-LATE-LIVE', 'status' => Payment::STATUS_AUTHORIZED])->save();

    // The payment window closes while the customer is still on the gateway page.
    $this->travel(20)->minutes();

    $this->get(route('payments.callback', ['Authority' => 'AUTH-LATE-LIVE', 'Status' => 'OK']))
        ->assertRedirect(route('bookings.show', $appointment->code))
        ->assertSessionHas('error', __('payments.expired_refund_pending'));

    $payment->refresh();

    expect($payment->status)->toBe(Payment::STATUS_PAID)
        ->and($payment->refunds()->sole()->status)->toBe(Refund::STATUS_FAILED)
        ->and($appointment->refresh()->status)->not->toBe(Appointment::STATUS_CONFIRMED);
});

it('keeps one refund record and its story when the late callback repeats', function () {
    $calls = useLiveLikeGateway();
    [$business, $service, $staff, $appointment, $payment] = $this->paidBookingWorld();
    $payment->forceFill(['authority' => 'AUTH-LATE-AGAIN', 'status' => Payment::STATUS_AUTHORIZED])->save();
    $this->travel(20)->minutes();

    $this->get(route('payments.callback', ['Authority' => 'AUTH-LATE-AGAIN', 'Status' => 'OK']));
    $this->get(route('payments.callback', ['Authority' => 'AUTH-LATE-AGAIN', 'Status' => 'OK']))
        ->assertSessionHas('info', __('payments.already_settled'));

    expect(Refund::query()->count())->toBe(1)
        ->and($calls->verify)->toBe(1)
        ->and($payment->refresh()->status)->toBe(Payment::STATUS_PAID);
});

it('records a declined payment as failed without asking the gateway to verify it', function () {
    $calls = useLiveLikeGateway();
    [$business, $service, $staff, $appointment, $payment] = $this->paidBookingWorld();
    $payment->forceFill(['authority' => 'AUTH-NOK', 'status' => Payment::STATUS_AUTHORIZED])->save();

    $this->get(route('payments.callback', ['Authority' => 'AUTH-NOK', 'Status' => 'NOK']))
        ->assertRedirect(route('bookings.show', $appointment->code))
        ->assertSessionHas('error', __('payments.failed_retry'));

    expect($payment->refresh()->status)->toBe(Payment::STATUS_FAILED)
        ->and($calls->verify)->toBe(0)
        ->and(Refund::query()->count())->toBe(0)
        ->and($appointment->refresh()->status)->toBe(Appointment::STATUS_PENDING_PAYMENT);
});

it('still says the money came back when the gateway did reverse it', function () {
    [$business, $service, $staff, $appointment, $payment] = $this->paidBookingWorld();
    $payment->forceFill(['authority' => 'AUTH-LATE-SANDBOX', 'status' => Payment::STATUS_AUTHORIZED])->save();
    $this->travel(20)->minutes();

    $this->get(route('payments.callback', ['Authority' => 'AUTH-LATE-SANDBOX', 'Status' => 'OK']))
        ->assertSessionHas('error', __('payments.expired_refunded'));

    expect($payment->refresh()->status)->toBe(Payment::STATUS_REFUNDED);
});
