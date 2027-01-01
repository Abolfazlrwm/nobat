<?php

namespace App\Services\Payment;

use App\Jobs\SendPaymentSms;
use App\Models\Appointment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookEndpoint;
use App\Notifications\PaymentConfirmed;
use App\Services\Webhook\WebhookDispatcher;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

/**
 * Orchestrates the whole paid-booking cycle:
 * invoice -> gateway session -> verify (idempotent) -> confirm / refund.
 */
class PaymentService
{
    /**
     * The verify lock must outlive the slowest gateway verify: ZarinPal runs
     * with a 10 s timeout and two retries. A lock that expired mid-verify let a
     * second callback verify the same payment and repeat every side effect.
     */
    private const VERIFY_LOCK_SECONDS = 60;

    public function __construct(
        private readonly PaymentManager $gateways,
    ) {}

    /**
     * Issue the invoice with a frozen snapshot of the purchase. Idempotent:
     * a canceled invoice is replaced, an open one is returned as-is.
     */
    public function openInvoice(Appointment $appointment): Invoice
    {
        $existing = $appointment->invoice()
            ->whereNotIn('status', [Invoice::STATUS_CANCELED, Invoice::STATUS_REFUNDED])
            ->first();

        if ($existing !== null) {
            return $existing;
        }

        $business = $appointment->business;
        $service = $appointment->service;

        $discountAmount = (int) ($appointment->discount_amount ?? 0);
        $payable = max(0, (int) $service->price - $discountAmount);

        return Invoice::create([
            'number' => (string) Str::ulid(),
            'business_id' => $business->id,
            'appointment_id' => $appointment->id,
            'amount' => $payable,
            'currency' => 'IRT',
            'status' => Invoice::STATUS_ISSUED,
            'snapshot' => [
                'business' => ['name' => $business->name, 'phone' => $business->phone, 'address' => $business->address],
                'service' => ['name' => $service->name, 'duration_minutes' => $service->duration_minutes, 'price' => $service->price],
                'staff' => $appointment->staff?->only('name', 'specialty'),
                'customer_name' => $appointment->customer_name,
                'customer_phone' => $appointment->customer_phone,
                'appointment_code' => $appointment->code,
                'starts_at' => $business->booking_timezone->local($appointment->starts_at)->format('Y-m-d\TH:i:s'),
                'timezone' => $business->booking_timezone->value,
                'discount' => $discountAmount > 0 ? [
                    'code' => $appointment->discountCode?->code,
                    'amount' => $discountAmount,
                ] : null,
            ],
            'issued_at' => now(),
            'due_at' => $appointment->payment_expires_at,
        ]);
    }

    /**
     * Start (or resume) a gateway session for the appointment's unpaid
     * invoice. A previous failed attempt always leads to a fresh payment
     * row with a fresh idempotency key; never to a reused session.
     *
     * @return array{payment: Payment, redirect_url: string}
     */
    public function startSession(Appointment $appointment): array
    {
        $invoice = $this->openInvoice($appointment);

        $payment = $appointment->payments()
            ->whereIn('status', [Payment::STATUS_INITIATED, Payment::STATUS_AUTHORIZED])
            ->first();

        if ($payment === null) {
            $payment = Payment::create([
                'appointment_id' => $appointment->id,
                'invoice_id' => $invoice->id,
                'gateway' => (string) config('nobat.payment.driver', 'log'),
                'amount' => (int) $invoice->amount,
                'status' => Payment::STATUS_INITIATED,
                'idempotency_key' => (string) Str::ulid(),
            ]);
        } elseif ($payment->invoice_id === null) {
            $payment->forceFill(['invoice_id' => $invoice->id])->save();
        }

        $redirectUrl = $this->payUrl($payment);

        return [
            'payment' => $payment->refresh(),
            'redirect_url' => $redirectUrl,
        ];
    }

    /**
     * Ask the gateway for a payment session and persist the authority.
     */
    public function payUrl(Payment $payment): string
    {
        $appointment = $payment->appointment()->with(['business', 'service'])->firstOrFail();

        $description = __('payments.gateway_description', ['code' => $appointment->code, 'business' => $appointment->business->name]);

        $result = $this->gateways->driver()->request(
            $payment,
            $description,
            route('payments.callback'),
        );

        $payment->forceFill([
            'authority' => $result['authority'],
            'status' => Payment::STATUS_AUTHORIZED,
        ])->save();

        return $result['redirect_url'];
    }

    /**
     * Handle the gateway redirect / webhook for one authority.
     *
     * Idempotency is enforced on three layers so a repeated webhook can
     * never record a second paid payment:
     *  1. a UNIQUE index on `authority` (one payment per gateway session)
     *  2. an atomic cache lock per payment (no concurrent double-verify)
     *  3. a settled-status guard re-checked inside the transaction/lock
     *
     * A payment verified after its hold expired is reversed where the gateway
     * allows it ("expired_refunded"). A live ZarinPal payment is refunded from
     * the merchant panel instead, so its failed refund row stays for follow-up
     * and the outcome ("expired_refund_pending") never claims the money is back.
     *
     * @return array{outcome: string, appointment: Appointment|null}
     */
    public function handleCallback(string $authority, bool $gatewaySaysOk): array
    {
        /** @var Payment|null $payment */
        $payment = Payment::query()->where('authority', $authority)->first();

        if ($payment === null) {
            Log::warning('Payment callback for unknown authority', [
                'authority' => $authority,
                'gateway_ok' => $gatewaySaysOk,
            ]);

            return ['outcome' => 'not_found', 'appointment' => null];
        }

        $appointment = $payment->appointment;

        Log::info('Payment callback received', [
            'payment_id' => $payment->id,
            'appointment_code' => $appointment?->code,
            'authority' => $authority,
            'gateway_ok' => $gatewaySaysOk,
            'current_status' => $payment->status,
        ]);

        if (! $gatewaySaysOk) {
            if (in_array($payment->status, [Payment::STATUS_INITIATED, Payment::STATUS_AUTHORIZED], true)) {
                $payment->forceFill([
                    'status' => Payment::STATUS_FAILED,
                    'error_message' => __('payments.abandoned_by_user'),
                ])->save();
            }

            Log::info('Payment callback — canceled by user', [
                'payment_id' => $payment->id,
                'appointment_code' => $appointment?->code,
            ]);

            return ['outcome' => 'canceled_by_user', 'appointment' => $appointment];
        }

        // Fast idempotent path: already settled, nothing to do.
        if (in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
            Log::info('Payment callback — already settled, fast path', [
                'payment_id' => $payment->id,
                'status' => $payment->status,
            ]);

            return ['outcome' => 'already_settled', 'appointment' => $appointment];
        }

        $lock = Cache::lock('payments:verify:'.$payment->id, self::VERIFY_LOCK_SECONDS);

        try {
            if (! $lock->get()) {
                // A concurrent verify is running; the webhook that follows
                // will hit the settled-status fast path instead.
                Log::info('Payment callback — verify lock busy', [
                    'payment_id' => $payment->id,
                ]);

                return ['outcome' => 'busy', 'appointment' => $appointment];
            }

            return DB::transaction(function () use ($payment) {
                $payment->refresh();

                if (in_array($payment->status, [Payment::STATUS_PAID, Payment::STATUS_REFUNDED], true)) {
                    return ['outcome' => 'already_settled', 'appointment' => $payment->appointment];
                }

                $result = $this->gateways->driver()->verify($payment);

                if (! $result['verified']) {
                    $payment->forceFill([
                        'status' => Payment::STATUS_FAILED,
                        'error_message' => $result['error'],
                        'verified_at' => now(),
                    ])->save();

                    Log::error('Payment verify failed', [
                        'payment_id' => $payment->id,
                        'appointment_code' => $payment->appointment?->code,
                        'error' => $result['error'],
                    ]);

                    return ['outcome' => 'verify_failed', 'appointment' => $payment->appointment];
                }

                $appointment = $payment->appointment()->with(['business', 'service', 'staff'])->firstOrFail();

                // Compare-and-set: only the callback that moves the row out of an
                // unsettled state may confirm, notify and fire webhooks. Locks can
                // expire; this conditional UPDATE cannot be won twice.
                $claimed = Payment::query()
                    ->whereKey($payment->id)
                    ->whereNotIn('status', [Payment::STATUS_PAID, Payment::STATUS_REFUNDED])
                    ->update([
                        'status' => Payment::STATUS_PAID,
                        'ref_id' => $result['ref_id'],
                        'card_pan' => $result['card_pan'],
                        'paid_at' => now(),
                        'verified_at' => now(),
                    ]);

                $payment->refresh();

                if ($claimed === 0) {
                    Log::info('Payment callback — settled concurrently, side effects skipped', [
                        'payment_id' => $payment->id,
                    ]);

                    return ['outcome' => 'already_settled', 'appointment' => $appointment];
                }

                // Money arrived, but the slot hold expired in the meantime:
                // the appointment is gone, so the payment is auto-reversed.
                if ($appointment->status !== Appointment::STATUS_PENDING_PAYMENT || $appointment->paymentExpired()) {
                    Log::warning('Payment verified but slot hold expired — auto-refunding', [
                        'payment_id' => $payment->id,
                        'appointment_code' => $appointment->code,
                        'appointment_status' => $appointment->status,
                    ]);

                    $refund = $this->refundPayment($payment, __('payments.refund_expired_reason'));

                    return [
                        'outcome' => $refund->status === Refund::STATUS_SUCCEEDED ? 'expired_refunded' : 'expired_refund_pending',
                        'appointment' => $appointment->refresh(),
                    ];
                }

                $appointment->forceFill(['status' => Appointment::STATUS_CONFIRMED])->save();

                $payment->invoice?->forceFill([
                    'status' => Invoice::STATUS_PAID,
                    'paid_at' => now(),
                ])->save();

                SendPaymentSms::dispatch($appointment->refresh(), app()->getLocale())->afterCommit();

                $appointment->customer?->notify(new PaymentConfirmed($appointment->refresh()));

                app(WebhookDispatcher::class)->dispatch(WebhookEndpoint::EVENT_PAYMENT_CONFIRMED, $appointment->business_id, [
                    'appointment_code' => $appointment->code,
                    'amount' => $payment->amount,
                    'ref_id' => $result['ref_id'],
                    'status' => Appointment::STATUS_CONFIRMED,
                ]);

                Log::info('Payment confirmed', [
                    'payment_id' => $payment->id,
                    'appointment_code' => $appointment->code,
                    'ref_id' => $result['ref_id'],
                    'amount' => $payment->amount,
                ]);

                return ['outcome' => 'paid', 'appointment' => $appointment];
            });
        } finally {
            optional($lock)->release();
        }
    }

    /**
     * Reverse a paid payment exactly once (idempotent by succeeded refund).
     */
    public function refundPayment(Payment $payment, string $reason): Refund
    {
        return DB::transaction(function () use ($payment, $reason) {
            // Row lock serialises concurrent cancels (guest + manager) on
            // databases with row locking, so only one refund is ever created.
            Payment::query()->whereKey($payment->id)->lockForUpdate()->first();
            $payment->refresh();

            $existing = $payment->refunds()->where('status', Refund::STATUS_SUCCEEDED)->first();

            if ($existing !== null) {
                Log::info('Payment refund — already refunded, idempotent fast path', [
                    'payment_id' => $payment->id,
                    'refund_id' => $existing->id,
                ]);

                return $existing;
            }

            $refund = Refund::create([
                'payment_id' => $payment->id,
                'amount' => $payment->amount,
                'status' => Refund::STATUS_PENDING,
                'reason' => $reason,
            ]);

            Log::info('Payment refund initiated', [
                'payment_id' => $payment->id,
                'refund_id' => $refund->id,
                'amount' => $refund->amount,
                'reason' => $reason,
            ]);

            try {
                $result = $this->gateways->driver()->refund($payment, $refund->amount);

                if ($result['succeeded']) {
                    $refund->forceFill([
                        'status' => Refund::STATUS_SUCCEEDED,
                        'gateway_refund_id' => $result['gateway_refund_id'],
                        'processed_at' => now(),
                        'meta' => ['simulated' => $result['simulated'] ?? false],
                    ])->save();

                    $payment->forceFill(['status' => Payment::STATUS_REFUNDED])->save();
                    $payment->invoice?->forceFill(['status' => Invoice::STATUS_REFUNDED])->save();

                    Log::info('Payment refund succeeded', [
                        'payment_id' => $payment->id,
                        'refund_id' => $refund->id,
                        'gateway_refund_id' => $result['gateway_refund_id'],
                    ]);
                } else {
                    $refund->forceFill([
                        'status' => Refund::STATUS_FAILED,
                        'processed_at' => now(),
                        'meta' => ['error' => $result['error']],
                    ])->save();

                    Log::error('Payment refund failed at the gateway', [
                        'payment_id' => $payment->id,
                        'refund_id' => $refund->id,
                        'error' => $result['error'],
                    ]);
                }
            } catch (Throwable $exception) {
                // A failed gateway reversal must not erase the record:
                // the refund row stays failed for manual follow-up.
                $refund->forceFill([
                    'status' => Refund::STATUS_FAILED,
                    'processed_at' => now(),
                    'meta' => ['error' => $exception->getMessage()],
                ])->save();

                Log::error('Payment refund threw — refund row marked failed for manual follow-up', [
                    'payment_id' => $payment->id,
                    'refund_id' => $refund->id,
                    'exception' => $exception->getMessage(),
                ]);
            }

            return $refund;
        });
    }

    /**
     * Cancel a paid appointment and refund its payment. Used when a
     * manager (or policy-authorized user) cancels a confirmed booking.
     */
    public function cancelPaidAppointment(Appointment $appointment, string $reason): ?Refund
    {
        $payment = $appointment->payments()->where('status', Payment::STATUS_PAID)->first();

        if ($payment === null) {
            return null;
        }

        return $this->refundPayment($payment, $reason);
    }

    /**
     * Expire unpaid holds and free their slots. Returns the released
     * appointments so callers can announce the freed slots to the
     * waitlist — an expired hold frees a real slot just like a cancel.
     *
     * @return Collection<int, Appointment>
     */
    public function releaseExpiredHolds(): Collection
    {
        $expired = Appointment::query()
            ->where('status', Appointment::STATUS_PENDING_PAYMENT)
            ->whereNotNull('payment_expires_at')
            ->where('payment_expires_at', '<', now())
            ->orderBy('id')
            ->limit(200)
            ->get();

        $released = collect();

        foreach ($expired as $appointment) {
            DB::transaction(function () use ($appointment, &$released) {
                $appointment->refresh();

                if ($appointment->status !== Appointment::STATUS_PENDING_PAYMENT) {
                    return;
                }

                $appointment->forceFill(['status' => Appointment::STATUS_EXPIRED])->save();

                $appointment->invoice?->forceFill(['status' => Invoice::STATUS_CANCELED])->save();

                $appointment->payments()
                    ->whereIn('status', [Payment::STATUS_INITIATED, Payment::STATUS_AUTHORIZED])
                    ->update(['status' => Payment::STATUS_CANCELED]);

                $released->push($appointment);
            });
        }

        return $released->values();
    }
}
