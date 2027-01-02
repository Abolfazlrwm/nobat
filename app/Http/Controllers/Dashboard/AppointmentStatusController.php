<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Jobs\SendReviewInviteSms;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Refund;
use App\Models\WebhookEndpoint;
use App\Notifications\AppointmentStatusChanged;
use App\Services\Booking\WaitlistPromotion;
use App\Services\Payment\PaymentService;
use App\Services\Webhook\WebhookDispatcher;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

class AppointmentStatusController extends Controller
{
    public function __construct(
        private readonly PaymentService $payments,
        private readonly WaitlistPromotion $waitlist,
    ) {}

    private function moveInQueue(Appointment $appointment, string $action): RedirectResponse
    {
        $changed = DB::transaction(function () use ($appointment, $action) {
            $staff = $appointment->business->activeStaff()->whereKey($appointment->staff_id)->lockForUpdate()->firstOrFail();
            $today = $staff->appointments()->where('business_id', $appointment->business_id)
                ->where('status', Appointment::STATUS_CONFIRMED)->onDate(today()->toDateString());
            $target = (clone $today)->whereKey($appointment->id)->whereNull('service_started_at');
            if ($action === 'arrive') {
                return $target->whereNull('arrived_at')->update(['arrived_at' => now()]);
            }
            if ($today->whereNotNull('service_started_at')->exists()) {
                return 0;
            }

            return $target->whereNotNull('arrived_at')->update(['service_started_at' => now()]);
        });

        return $changed === 1 ? back()->with('success', __('reception.saved')) : back()->withErrors(['reception' => __('reception.unavailable')]);
    }

    public function update(Request $request, Appointment $appointment): RedirectResponse
    {
        $this->authorize('changeStatus', $appointment);

        if ($request->has('reception')) {
            $data = $request->validate([
                'reception' => ['required', Rule::in(['arrive', 'start'])],
                'status' => ['prohibited'],
            ]);

            return $this->moveInQueue($appointment, $data['reception']);
        }

        $validated = $request->validate([
            'status' => ['required', Rule::in(Appointment::STATUSES)],
        ], [
            'status.required' => __('appointment.status_required'),
            'status.in' => __('appointment.status_in'),
        ]);

        $status = $validated['status'];

        if (! $appointment->canTransitionTo($status)) {
            return back()->withErrors([
                'status' => __('appointment.status_invalid', ['from' => $appointment->localizedStatusLabel()]),
            ]);
        }

        $wasPaid = $appointment->payments()->where('status', Payment::STATUS_PAID)->exists();

        // Refund before the status moves, exactly like the guest flow: if the
        // gateway reversal fails, the booking and the money stay together and
        // the manager is told, instead of a cancelled booking keeping the money.
        if ($status === Appointment::STATUS_CANCELLED && $wasPaid) {
            $refund = $this->payments->cancelPaidAppointment($appointment, __('appointment.cancel_note'));

            if ($refund !== null && $refund->status !== Refund::STATUS_SUCCEEDED) {
                return back()->withErrors(['status' => __('appointment.refund_failed_keep')]);
            }
        }

        $previousStatus = $appointment->status;

        if ($status === Appointment::STATUS_NO_SHOW) {
            // A check-in racing this request wins if it reached the database first.
            $changed = $appointment->business->appointments()->whereKey($appointment->id)
                ->where('staff_id', $appointment->staff_id)->where('status', Appointment::STATUS_CONFIRMED)
                ->where('starts_at', '<=', now())->whereNull('arrived_at')->update(['status' => $status]);
            if (! $changed) {
                return back()->withErrors(['status' => __('reception.unavailable')]);
            }
            $appointment->refresh();
        } elseif ($status === Appointment::STATUS_COMPLETED && $appointment->service_started_at !== null) {
            $changed = $appointment->business->appointments()->whereKey($appointment->id)
                ->where('status', Appointment::STATUS_CONFIRMED)->whereNotNull('service_started_at')->update(['status' => $status]);
            if (! $changed) {
                return back()->withErrors(['reception' => __('reception.unavailable')]);
            }
            $appointment->refresh();
        } else {
            $appointment->update(['status' => $status]);
        }

        app(WebhookDispatcher::class)
            ->dispatch(
                WebhookEndpoint::EVENT_APPOINTMENT_STATUS_CHANGED,
                $appointment->business_id,
                WebhookDispatcher::appointmentData($appointment) + ['previous_status' => $previousStatus],
            );

        $appointment->customer?->notify(new AppointmentStatusChanged($appointment));

        // A finished appointment is the moment the memory is fresh — invite
        // the customer to rate it. Reviews are entered with the tracking
        // code on the business page, so the sms carries both; guests have
        // no in-app notification at all, this is their only channel.
        if ($status === Appointment::STATUS_COMPLETED
            && filled($appointment->customer_phone)
            && ! $appointment->review()->exists()) {
            $appointment->forceFill(['review_invited_at' => now()])->save();

            SendReviewInviteSms::dispatch(
                $appointment,
                route('businesses.show', $appointment->business->slug),
                $appointment->locale ?: app()->getLocale(),
            )->afterCommit();
        }

        // A freed slot may be exactly what waitlisted customers hoped for —
        // announce it automatically (sms + notified stamp) instead of leaving
        // the manager to phone them one by one.
        $promoted = 0;

        if ($status === Appointment::STATUS_CANCELLED) {
            $promoted = $this->waitlist->announceFreedSlot($appointment);
        }

        $response = back()->with('success', __('appointment.status_changed'));

        if ($promoted > 0) {
            $response = $response->with('info', __('waitlist.slot_freed', ['n' => $promoted]));
        }

        return $response;
    }
}
