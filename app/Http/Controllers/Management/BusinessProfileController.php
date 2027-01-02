<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\UpdateBusinessProfileRequest;
use App\Services\Booking\SlotGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The details customers see on the booking page and in the directory, kept
 * up to date by the business's own manager. The booking address, the
 * directory category, visibility and payment rules stay with the platform
 * operator, so the form never accepts them.
 */
class BusinessProfileController extends Controller
{
    use ResolvesManagedBusiness;

    public function edit(Request $request, SlotGenerator $slots): Response
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);
        $this->authorize('manage', $business);

        // Probe one named service, not an optimistic count of weekly shifts.
        $sample = $business->activeServices()->where('duration_minutes', '>', 0)
            ->reorder('duration_minutes')->orderBy('id')->first();
        $hasStaff = $business->activeStaff()->exists();
        $opening = $sample && $hasStaff && $business->is_active
            ? $slots->firstAvailableDay($business, $sample, null)->first()
            : null;

        return Inertia::render('dashboard/BusinessProfile', [
            'readiness' => [
                'contact' => filled($business->name) && filled($business->phone),
                'service' => $sample !== null,
                'team' => $hasStaff,
                'hours' => $business->workingHours()->whereNull('staff_id')->whereColumn('ends_at', '>', 'starts_at')->exists(),
                'sample' => $sample?->name,
                'opening' => $opening?->startsAt->format('Y-m-d\TH:i:s'),
            ],
            'business' => [
                'id' => $business->id,
                'name' => $business->name,
                'slug' => $business->slug,
                'phone' => $business->phone,
                'address' => $business->address,
                'description' => $business->description,
                'category_label' => $business->localizedCategoryLabel(),
                'is_active' => $business->is_active,
                'payment_required' => $business->payment_required,
                'payment_deadline_minutes' => $business->payment_deadline_minutes,
            ],
        ]);
    }

    public function update(UpdateBusinessProfileRequest $request): RedirectResponse
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);
        $this->authorize('manage', $business);

        $business->update($request->validated());

        return back();
    }
}
