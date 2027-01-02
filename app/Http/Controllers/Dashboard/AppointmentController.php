<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Staff;
use App\Services\Booking\SlotGenerator;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function propose(Request $request, Appointment $appointment, SlotGenerator $slots): RedirectResponse
    {
        $business = $appointment->business;
        $this->authorize('manage', $business);
        $data = $request->validate(['proposed_at' => ['present', 'nullable', 'date_format:Y-m-d\TH:i:s']]);
        if (! $appointment->canOfferTime()) {
            return back()->withErrors(['proposed_at' => __('bookings.guest_not_reschedulable')]);
        }

        $time = null;
        if ($data['proposed_at'] !== null) {
            $time = CarbonImmutable::parse($data['proposed_at']);
            $staff = $business->activeStaff()->findOrFail($appointment->staff_id);
            $service = $business->activeServices()->findOrFail($appointment->service_id);
            $options = $slots->generate($business, $service, $staff, $time->startOfDay());
            if ($time->equalTo($appointment->starts_at) || ! $options->contains(fn ($slot) => $slot->startsAt->equalTo($time))) {
                return back()->withErrors(['proposed_at' => __('bookings.slot_unavailable')]);
            }
        }

        $updated = $business->appointments()->whereKey($appointment->id)
            ->where('status', Appointment::STATUS_CONFIRMED)->where('starts_at', $appointment->starts_at)
            ->where('staff_id', $appointment->staff_id)->update(['proposed_at' => $time]);

        return $updated ? back() : back()->withErrors(['proposed_at' => __('bookings.guest_not_reschedulable')]);
    }

    public function index(Request $request): Response
    {
        $user = $request->user();

        $query = Appointment::query()
            ->visibleTo($user)
            ->with(['service:id,name,duration_minutes', 'staff:id,name', 'business:id,name,slug,owner_id']);

        if ($request->filled('status') && in_array($request->string('status'), Appointment::STATUSES, true)) {
            $query->where('status', $request->string('status'));
        }

        if ($request->filled('date')) {
            $query->onDate($request->string('date'));
        }

        if ($request->filled('staff_id')) {
            $query->where('staff_id', $request->integer('staff_id'));
        }

        $appointments = $query
            ->orderByDesc('starts_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (Appointment $appointment): array => [
                'id' => $appointment->id,
                'code' => $appointment->code,
                'customer_name' => $appointment->customer_name,
                'customer_phone' => $appointment->customer_phone,
                'starts_at' => $appointment->starts_at->format('Y-m-d\TH:i:s'),
                'status' => $appointment->status,
                'status_label' => Appointment::STATUS_LABELS[$appointment->status] ?? $appointment->status,
                'service_name' => $appointment->service?->name,
                'staff_name' => $appointment->staff?->name,
                'business_name' => $appointment->business?->name,
                'offer' => $appointment->canOfferTime() && $user->can('manage', $appointment->business) ? [
                    'business' => $appointment->business->slug,
                    'service_id' => $appointment->service_id,
                    'staff_id' => $appointment->staff_id,
                    'time' => $appointment->proposed_at?->format('Y-m-d\TH:i:s'),
                ] : null,
            ]);

        $staffOptions = Staff::query()
            ->where('business_id', $user->ownedBusinesses()->first()?->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('dashboard/Appointments', [
            'appointments' => $appointments,
            'filters' => [
                'status' => $request->string('status')->toString() ?: null,
                'date' => $request->string('date')->toString() ?: null,
                'staff_id' => $request->integer('staff_id') ?: null,
            ],
            'statuses' => collect(Appointment::STATUSES)
                ->map(fn (string $status) => ['value' => $status, 'label' => Appointment::STATUS_LABELS[$status]])
                ->values(),
            'staff_options' => $staffOptions,
        ]);
    }
}
