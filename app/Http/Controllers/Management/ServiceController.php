<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\SaveServiceRequest;
use App\Models\Business;
use App\Models\Service;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class ServiceController extends Controller
{
    use ResolvesManagedBusiness;

    public function index(Request $request): Response
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        $services = $business->services()
            ->orderBy('sort_order')
            ->orderBy('id')
            ->get()
            ->map(fn (Service $service) => [
                'id' => $service->id,
                'name' => $service->name,
                'duration_minutes' => $service->duration_minutes,
                'price' => $service->price,
                'is_active' => $service->is_active,
                'sort_order' => $service->sort_order,
                'staff_ids' => $service->staff_ids,
            ]);

        return Inertia::render('dashboard/Services', [
            'business' => ['id' => $business->id, 'name' => $business->name],
            'services' => $services,
            'staff' => $business->staff()->orderBy('name')->get(['id', 'name', 'is_active']),
        ]);
    }

    public function store(SaveServiceRequest $request): RedirectResponse
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);
        $this->authorize('manage', $business);

        $business->services()->create($this->attributes($request, $business));

        return back()->with('success', __('service.created'));
    }

    public function update(SaveServiceRequest $request, Service $service): RedirectResponse
    {
        $this->authorize('manage', $service);

        $service->update($this->attributes($request, $service->business));

        return back()->with('success', __('service.updated'));
    }

    /** @return array<string, mixed> */
    private function attributes(SaveServiceRequest $request, Business $business): array
    {
        $data = $request->validated();
        if (isset($data['staff_ids'])) {
            $ids = array_map('intval', $data['staff_ids']);
            if ($business->staff()->whereKey($ids)->count() !== count($ids)) {
                throw ValidationException::withMessages(['staff_ids' => __('validation.exists', ['attribute' => 'staff'])]);
            }
            $data['staff_ids'] = $ids;
        }

        return $data;
    }

    public function destroy(Service $service): RedirectResponse
    {
        $this->authorize('manage', $service);

        if ($service->appointments()->exists()) {
            return back()->withErrors([
                'service' => __('service.has_appointments'),
            ]);
        }

        $service->delete();

        return back()->with('success', __('service.deleted'));
    }
}
