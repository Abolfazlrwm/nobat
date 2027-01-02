<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Staff;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();

        $ownerId = $user->ownedBusinesses()->orderBy('id')->value('id');
        $teamId = $ownerId ?? $user->staffProfiles()->active()->orderBy('id')->value('business_id');
        $queue = $teamId === null ? null : Appointment::query()
            ->where('business_id', $teamId)
            ->whereHas('staff', function ($query) use ($teamId, $ownerId, $user) {
                $query->where('business_id', $teamId)->active();
                if ($ownerId === null) {
                    $query->where('user_id', $user->id);
                }
            })
            ->where('status', Appointment::STATUS_CONFIRMED)->onDate(today()->toDateString())
            ->with(['staff:id,name', 'service:id,name'])
            ->orderByRaw('case when service_started_at is not null then 0 when arrived_at is not null then 1 else 2 end')
            ->orderBy('arrived_at')->orderBy('starts_at')->orderBy('id')->get()
            ->map(fn (Appointment $visit) => [
                'id' => $visit->id,
                'name' => $visit->customer_name,
                'staff' => $visit->staff?->name,
                'service' => $visit->service?->name,
                'time' => $visit->starts_at->format('H:i'),
                'arrival' => $visit->arrived_at?->format('H:i'),
                'start' => $visit->service_started_at?->format('H:i'),
            ]);

        $query = Appointment::query()
            ->visibleTo($user)
            ->with(['service:id,name,duration_minutes', 'staff:id,name,user_id', 'business:id,name,owner_id']);

        $businessId = $user->isSuperAdmin() ? $request->integer('business_id') ?: null : null;
        if ($businessId) {
            $query->where('business_id', $businessId);
        }

        $status = $request->string('status')->toString();
        if (in_array($status, Appointment::STATUSES, true)) {
            $query->where('status', $status);
        }

        if ($request->filled('date')) {
            $query->onDate($request->string('date')->toString());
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
                'can_mark_absent' => $appointment->canTransitionTo(Appointment::STATUS_NO_SHOW) && $user->can('changeStatus', $appointment),
                'status_label' => Appointment::STATUS_LABELS[$appointment->status] ?? $appointment->status,
                'service_name' => $appointment->service?->name,
                'staff_name' => $appointment->staff?->name,
                'business_name' => $appointment->business?->name,
            ]);

        $staffOptions = Staff::query()
            ->where('business_id', $businessId ?? $user->ownedBusinesses()->first()?->id)
            ->orderBy('name')
            ->get(['id', 'name']);

        return Inertia::render('dashboard/Appointments', [
            'reception' => $queue,
            'appointments' => $appointments,
            'filters' => [
                'business_id' => $businessId,
                'status' => in_array($status, Appointment::STATUSES, true) ? $status : null,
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
