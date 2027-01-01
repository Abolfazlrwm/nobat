<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\UpdateBusinessProfileRequest;
use App\Models\BusinessPhoto;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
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
                'brand_color' => $business->brand_color,
                'hours' => $business->publicHours(),
                'timezone' => config('app.timezone'),
                'photos' => $business->photos->map(fn (BusinessPhoto $photo) => [
                    'id' => $photo->id,
                    'url' => $photo->url,
                    'caption' => $photo->caption,
                    'is_cover' => $photo->is_cover,
                    'is_logo' => $photo->is_logo,
                ]),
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

        $data = $request->validated();
        DB::transaction(function () use ($business, $data): void {
            $business->newQuery()->whereKey($business->id)->lockForUpdate()->firstOrFail();
            $business->update(Arr::except($data, ['logo_id', 'cover_id']));

            foreach (['logo_id' => 'is_logo', 'cover_id' => 'is_cover'] as $field => $flag) {
                if (! array_key_exists($field, $data)) {
                    continue;
                }

                $id = $data[$field];
                if ($id === null && $field === 'cover_id') {
                    continue;
                }

                $photo = $id === null ? null : $business->photos()->whereKey($id)->lockForUpdate()->first();
                if ($id !== null && ! $photo) {
                    throw ValidationException::withMessages([$field => __('validation.exists', ['attribute' => $field])]);
                }

                $business->photos()->where($flag, true)->update([$flag => false]);
                $photo?->forceFill([$flag => true])->save();
            }
        });

        return back();
    }
}
