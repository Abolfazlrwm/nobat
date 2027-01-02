<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\UpdateBusinessProfileRequest;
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

    public function edit(Request $request): Response
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);
        $this->authorize('manage', $business);

        return Inertia::render('dashboard/BusinessProfile', [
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
                ...$business->booking_timezone->calendarContext(),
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
