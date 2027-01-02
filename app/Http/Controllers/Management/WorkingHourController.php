<?php

namespace App\Http\Controllers\Management;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Http\Requests\Management\SaveWorkingHoursRequest;
use App\Models\Appointment;
use App\Models\Business;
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
            'impact' => $request->session()->get('hours.impact.'.$business->id),
            'exceptions' => $business->schedule_exceptions ?? [],
            'staff' => $business->staff()->orderBy('name')->get(['id', 'name']),
            'windows' => $windows,
            'weekdays' => collect(WorkingHour::WEEKDAY_NAMES)
                ->map(fn (string $name, int $value) => ['value' => $value, 'label' => $name])
                ->values(),
        ]);
    }

    /**
     * @param  array<string, array<string, mixed>>  $rules
     * @return list<array<string, mixed>>
     */
    private function affectedVisits(Business $business, array $rules): array
    {
        $dates = array_unique(array_column($rules, 'date'));
        if ($dates === []) {
            return [];
        }

        $visits = $business->appointments()
            ->whereIn('status', [Appointment::STATUS_PENDING, Appointment::STATUS_CONFIRMED, Appointment::STATUS_PENDING_PAYMENT])
            ->where('ends_at', '>', now())
            ->whereBetween('starts_at', [min($dates).' 00:00:00', max($dates).' 23:59:59'])
            ->whereIn(\Illuminate\Support\Facades\DB::raw('date(starts_at)'), $dates)
            ->orderBy('starts_at')->orderBy('id')
            ->select(['id', 'staff_id', 'status', 'starts_at', 'ends_at', 'payment_expires_at'])->cursor();

        $result = [];
        foreach ($visits as $visit) {
            if ($visit->status === Appointment::STATUS_PENDING_PAYMENT && $visit->paymentExpired()) {
                continue;
            }
            $date = $visit->starts_at->toDateString();
            $day = $rules[$date.'/all'] ?? null;
            $outside = $day && ($day['kind'] === 'closed'
                || $visit->starts_at->format('H:i:s') < $day['starts_at'].':00'
                || $visit->ends_at->format('H:i:s') > $day['ends_at'].':00');
            if ($outside || isset($rules[$date.'/'.$visit->staff_id])) {
                $result[] = [
                    'id' => $visit->id,
                    'staff_id' => $visit->staff_id,
                    'date' => $date,
                    'start' => $visit->starts_at->format('H:i'),
                    'end' => $visit->ends_at->format('H:i'),
                    'status' => $visit->status,
                ];
            }
        }

        return $result;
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
            $visits = $this->affectedVisits($business, $rules);
            if ($visits !== []) {
                // This version changes if the draft or any affected appointment changes.
                $version = hash('sha256', json_encode([$business->id, $rules, $visits], JSON_THROW_ON_ERROR));
                if ($request->input('reviewed') !== $version) {
                    return back()->withErrors(['exceptions' => __('hours.review')])
                        ->with('hours.impact.'.$business->id, [
                            'version' => $version,
                            'count' => count($visits),
                            'visits' => array_slice($visits, 0, 30),
                        ]);
                }
            }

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
