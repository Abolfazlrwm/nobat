<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\SaveWorkingHoursRequest;
use App\Models\WorkingHour;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

class WorkingHourController extends Controller
{
    use ResolvesManagedBusiness;

    public function index(Request $request): Response
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);

        $windows = $business->workingHours()
            ->whereNull('staff_id')
            ->orderBy('weekday')
            ->orderBy('starts_at')
            ->get()
            ->map(fn (WorkingHour $hour): array => [
                'id' => $hour->id,
                'weekday' => $hour->weekday,
                'weekday_name' => $hour->weekdayName(),
                'starts_at' => $hour->starts_at->format('H:i'),
                'ends_at' => $hour->ends_at->format('H:i'),
            ]);

        return Inertia::render('dashboard/WorkingHours', [
            'business' => ['id' => $business->id, 'name' => $business->name],
            'exceptions' => $business->schedule_exceptions ?? [],
            'staff' => $business->staff()->orderBy('name')->get(['id', 'name']),
            'windows' => $windows,
            'weekdays' => collect(WorkingHour::WEEKDAY_NAMES)
                ->map(fn (string $name, int $value) => ['value' => $value, 'label' => $name])
                ->values(),
        ]);
    }

    /**
     * Replace the whole business-level schedule in one request.
     */
    public function store(SaveWorkingHoursRequest $request): RedirectResponse
    {
        $business = $this->managedBusiness($request, $request->integer('business_id') ?: null);
        $this->authorize('manage', $business);

        if ($request->has('exceptions')) {
            $staff = $business->staff()->pluck('id');
            $rules = [];
            foreach ($request->validated('exceptions') as $index => $row) {
                $id = $row['kind'] === 'leave' ? (int) $row['staff_id'] : null;
                if ($id !== null && ! $staff->containsStrict($id)) {
                    throw ValidationException::withMessages(["exceptions.{$index}.staff_id" => __('validation.exists', ['attribute' => 'staff'])]);
                }
                $key = $row['date'].'/'.($id ?? 'all');
                if (isset($rules[$key])) {
                    throw ValidationException::withMessages(["exceptions.{$index}.date" => __('hours.duplicate_exception')]);
                }
                $rules[$key] = [
                    'date' => $row['date'],
                    'kind' => $row['kind'],
                    'staff_id' => $id,
                    'starts_at' => $row['kind'] === 'special' ? $row['starts_at'] : null,
                    'ends_at' => $row['kind'] === 'special' ? $row['ends_at'] : null,
                ];
            }
            ksort($rules);
            $business->forceFill(['schedule_exceptions' => array_values($rules)])->save();

            return back()->with('success', __('hours.saved'));
        }

        $windows = collect($request->validated('windows'));

        $business->workingHours()->whereNull('staff_id')->delete();

        foreach ($windows as $window) {
            $business->workingHours()->create([
                'staff_id' => null,
                'weekday' => $window['weekday'],
                'starts_at' => $window['starts_at'],
                'ends_at' => $window['ends_at'],
            ]);
        }

        return back()->with('success', __('hours.saved'));
    }

    public function destroy(WorkingHour $workingHour): RedirectResponse
    {
        $this->authorize('manage', $workingHour);

        $workingHour->delete();

        return back()->with('success', __('hours.deleted'));
    }
}
