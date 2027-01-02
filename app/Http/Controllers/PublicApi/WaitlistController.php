<?php

namespace App\Http\Controllers\PublicApi;

use App\Http\Controllers\Controller;
use App\Models\Business;
use App\Models\WaitlistEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class WaitlistController extends Controller
{
    /**
     * A customer whose preferred day is fully booked leaves their contact
     * details here; the business reaches out when a slot frees up.
     */
    public function store(Request $request, Business $business): RedirectResponse|JsonResponse
    {
        // Deactivated businesses vanish from the public directory; their
        // waitlist endpoint must stop collecting phone numbers too, not
        // just their booking page.
        abort_unless($business->is_active, 404);

        $data = $request->validate([
            'service_id' => ['required', 'integer'],
            'desired_date' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'],
            'customer_name' => ['required', 'string', 'max:100'],
            'customer_phone' => ['required', 'string', 'regex:/^09\d{9}$/'],
            'note' => ['nullable', 'string', 'max:300'],
        ], [
            'service_id.required' => __('waitlist.service_required'),
            'desired_date.required' => __('waitlist.date_required'),
            'desired_date.after_or_equal' => __('waitlist.date_past'),
            'customer_name.required' => __('waitlist.name_required'),
            'customer_phone.required' => __('waitlist.phone_required'),
            'customer_phone.regex' => __('waitlist.phone_invalid'),
        ]);

        $service = $business->services()->active()->findOrFail($data['service_id']);

        // Two requests from the same phone for the same day used to both
        // pass the exists() check and create duplicate waitlist rows. Hold
        // a per-phone-per-date lock for ten seconds — long enough to
        // serialize the check-and-insert, short enough to release on a
        // crash. Losers of the race get the duplicate response.
        $lock = Cache::lock("waitlist:join:{$data['customer_phone']}:{$data['desired_date']}", 10);

        if (! $lock->get()) {
            return $this->duplicateResponse($request);
        }

        try {
            $requestedStaff = $request->filled('staff_id')
                ? $business->activeStaff()->findOrFail($request->integer('staff_id'))
                : null;
            abort_if($requestedStaff !== null && ! $service->allowsStaff($requestedStaff), 404);

            $alreadyWaiting = $business->waitlistEntries()
                ->where('service_id', $service->id)
                ->where('customer_phone', $data['customer_phone'])
                ->whereDate('desired_date', $data['desired_date'])
                ->waiting()
                ->exists();

            if ($alreadyWaiting) {
                return $this->duplicateResponse($request);
            }

            $business->waitlistEntries()->create([
                'service_id' => $service->id,
                'staff_id' => $requestedStaff?->id,
                'user_id' => $request->user()?->id,
                'desired_date' => $data['desired_date'],
                'customer_name' => $data['customer_name'],
                'customer_phone' => $data['customer_phone'],
                'locale' => app()->getLocale(),
                'status' => WaitlistEntry::STATUS_WAITING,
                'note' => $data['note'] ?? null,
            ]);
        } finally {
            $lock->release();
        }

        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'joined',
                'message' => __('waitlist.joined'),
            ], 201);
        }

        return back()->with('success', __('waitlist.joined'));
    }

    private function duplicateResponse(Request $request): JsonResponse|RedirectResponse
    {
        if ($request->wantsJson()) {
            return response()->json([
                'status' => 'duplicate',
                'message' => __('waitlist.duplicate'),
            ], 409);
        }

        return back()->with('info', __('waitlist.duplicate'));
    }
}
