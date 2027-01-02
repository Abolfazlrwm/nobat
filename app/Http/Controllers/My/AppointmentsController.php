<?php

namespace App\Http\Controllers\My;

use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Invoice;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentsController extends Controller
{
    /**
     * The signed-in customer's own history: what is coming, what already
     * happened. Guest bookings adopted at login live here beside the
     * account-native ones — one ledger, one person.
     */
    public function index(Request $request): Response
    {
        $appointments = Appointment::query()
            ->where('user_id', $request->user()->id)
            ->with(['business:id,name,slug,is_active', 'service:id,name,is_active,business_id', 'staff:id,name,is_active,business_id', 'invoice:invoices.id,invoices.appointment_id,invoices.number,invoices.status'])
            ->orderBy('starts_at')
            ->get();

        [$upcoming, $past] = $appointments->partition(
            fn (Appointment $appointment): bool => Carbon::parse($appointment->starts_at)->isFuture()
                && ! in_array($appointment->status, [Appointment::STATUS_CANCELLED, Appointment::STATUS_EXPIRED], true)
        );
        // All occurrences visible to this account are already in chronological order.
        // Build sibling lists from that same ownership-scoped result, without more queries.
        $siblingsByToken = [];
        foreach ($appointments as $appointment) {
            if ($appointment->series_token !== null) {
                $siblingsByToken[$appointment->series_token][$appointment->id] = [
                    'code' => $appointment->code,
                    'starts_at' => Carbon::parse($appointment->starts_at)->toIso8601String(),
                    'status' => $appointment->status,
                    'status_label' => $appointment->localizedStatusLabel(),
                ];
            }
        }

        return Inertia::render('my/Appointments', [
            'upcoming' => $this->shape($upcoming->values(), $siblingsByToken),
            'past' => $this->shape($past->sortByDesc('starts_at')->values(), $siblingsByToken),
        ]);
    }

    /**
     * @param  Collection<int, Appointment>  $appointments
     * @param  array<string, array<int, array<string, string>>>  $siblingsByToken
     * @return list<array<string, mixed>>
     */
    private function shape(Collection $appointments, array $siblingsByToken): array
    {
        return $appointments->map(fn (Appointment $appointment): array => [
            'code' => $appointment->code,
            'starts_at' => Carbon::parse($appointment->starts_at)->toIso8601String(),
            'ends_at' => Carbon::parse($appointment->ends_at)->toIso8601String(),
            'status' => $appointment->status,
            'status_label' => $appointment->localizedStatusLabel(),
            'cancellable' => $this->cancellable($appointment),
            'rebook_url' => $appointment->status === Appointment::STATUS_COMPLETED
                && $appointment->business->is_active && $appointment->service->is_active && $appointment->staff?->is_active
                && $appointment->service->business_id === $appointment->business_id && $appointment->staff->business_id === $appointment->business_id
                ? route('businesses.show', [
                    'business' => $appointment->business->slug,
                    'service_id' => $appointment->service_id,
                    'staff_id' => $appointment->staff_id,
                ]) : null,
            'business' => ['name' => $appointment->business->name, 'slug' => $appointment->business->slug],
            'service_name' => $appointment->service->name,
            'staff_name' => $appointment->staff?->name,
            'invoice_pdf_url' => ($appointment->invoice !== null && $appointment->invoice->status === Invoice::STATUS_PAID)
                ? URL::signedRoute('invoices.pdf', $appointment->invoice->number, now()->addDays(7))
                : null,
            'series_token' => $appointment->series_token,
            'series' => array_values(array_diff_key($siblingsByToken[$appointment->series_token] ?? [], [$appointment->id => true])),
        ])->all();
    }

    /**
     * Mirror of the guest-cancel gate — the page shows the button only
     * when the server would actually accept it.
     */
    private function cancellable(Appointment $appointment): bool
    {
        return in_array($appointment->status, [
            Appointment::STATUS_PENDING,
            Appointment::STATUS_PENDING_PAYMENT,
            Appointment::STATUS_CONFIRMED,
        ], true)
            && Carbon::parse($appointment->starts_at)->isFuture();
    }
}
