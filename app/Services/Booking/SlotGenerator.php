<?php

namespace App\Services\Booking;

use App\Models\Appointment;
use App\Models\Business;
use App\Models\Service;
use App\Models\Staff;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Computes the bookable slots of a service for a given date.
 *
 * Rules applied, in order:
 *  1. The business and service must be active.
 *  2. The date must be within [today, today + max_advance_days].
 *  3. Only working-hour windows of that weekday are considered.
 *     Staff-specific hours override the business defaults; when a
 *     staff member has no hours of their own, the business hours apply.
 *  4. Slots start every `service.duration_minutes` and must fit
 *     entirely inside the window.
 *  5. Slots in the past or within the lead time are dropped.
 *  6. Overlaps with blocking appointments (pending/confirmed/completed)
 *     are removed per staff member.
 */
class SlotGenerator
{
    public function __construct(
        private readonly int $leadTimeMinutes,
        private readonly int $maxAdvanceDays,
    ) {}

    /**
     * @param  Appointment|null  $except  an appointment whose own slot must not block the grid — rescheduling moves a row that still holds its old slot
     * @param  bool  $ignoreAdvanceWindow  standing series are the one legitimate way to book past the advance window: occurrence one anchors to a real generated slot, later weeks derive from the same weekday grid — the window still guards every ordinary booking
     * @return Collection<int, Slot>
     */
    public function generate(Business $business, Service $service, ?Staff $staff, CarbonImmutable $date, ?Appointment $except = null, bool $ignoreAdvanceWindow = false): Collection
    {
        if (! $business->is_active || ! $service->is_active) {
            return collect();
        }

        $today = CarbonImmutable::today();

        if (! $ignoreAdvanceWindow && ($date->lt($today) || $date->gt($today->addDays($this->maxAdvanceDays)))) {
            return collect();
        }

        $weekday = WorkingHour::weekdayFromCarbon($date);
        $staffCandidates = $this->staffCandidatesFor($business, $staff);

        if ($staffCandidates->isEmpty()) {
            return collect();
        }

        $hours = WorkingHour::query()
            ->where('business_id', $business->id)
            ->where('weekday', $weekday)
            ->where(fn ($query) => $query->whereNull('staff_id')->orWhereIn('staff_id', $staffCandidates->pluck('id')))
            ->orderBy('starts_at')
            ->get()
            ->groupBy('staff_id');

        if ($hours->isEmpty()) {
            return collect();
        }

        $busy = $this->busyIntervals($staffCandidates, $date, $except);
        $earliestStart = CarbonImmutable::now()->addMinutes($this->leadTimeMinutes);
        $defaults = $hours->get('', collect());
        $starts = $staffByStart = [];

        foreach ($staffCandidates as $candidate) {
            foreach ($hours->get($candidate->id, $defaults) as $window) {
                $cursor = $date->setTimeFrom($window->starts_at);
                $end = $date->setTimeFrom($window->ends_at);

                while (($slotEnd = $cursor->addMinutes($service->duration_minutes))->lte($end)) {
                    if ($cursor->gte($earliestStart) && ! $this->overlaps($busy[$candidate->id] ?? [], $cursor, $slotEnd)) {
                        $starts[$cursor->timestamp] = $cursor;
                        $staffByStart[$cursor->timestamp][$candidate->id] = $candidate->id;
                    }
                    $cursor = $slotEnd;
                }
            }
        }

        ksort($starts);

        return collect($starts)->map(fn (CarbonImmutable $start) => new Slot(
            $start,
            $start->addMinutes($service->duration_minutes),
            array_values($staffByStart[$start->timestamp]),
        ))->values();
    }

    /**
     * Staff members whose schedule the customer may book.
     *
     * @return Collection<int, Staff>
     */
    private function staffCandidatesFor(Business $business, ?Staff $staff): Collection
    {
        if ($staff !== null) {
            if ($staff->business_id !== $business->id || ! $staff->is_active) {
                return collect();
            }

            return collect([$staff]);
        }

        return $business->activeStaff()->orderBy('id')->get();
    }

    /**
     * Blocking appointments grouped by staff id.
     *
     * @param  Collection<int, Staff>  $staffCandidates
     * @return array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>
     */
    private function busyIntervals(Collection $staffCandidates, CarbonImmutable $date, ?Appointment $except = null): array
    {
        $appointments = Appointment::query()
            ->whereIn('staff_id', $staffCandidates->pluck('id'))
            ->blocking()
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->id))
            ->whereBetween('starts_at', [$date->startOfDay(), $date->endOfDay()])
            ->get(['staff_id', 'starts_at', 'ends_at']);

        $busy = [];

        foreach ($appointments as $appointment) {
            $busy[$appointment->staff_id][] = [
                CarbonImmutable::parse($appointment->starts_at),
                CarbonImmutable::parse($appointment->ends_at),
            ];
        }

        return $busy;
    }

    /**
     * @param  list<array{0: CarbonImmutable, 1: CarbonImmutable}>  $intervals
     */
    private function overlaps(array $intervals, CarbonImmutable $startsAt, CarbonImmutable $endsAt): bool
    {
        foreach ($intervals as [$start, $end]) {
            if ($startsAt->lt($end) && $start->lt($endsAt)) {
                return true;
            }
        }

        return false;
    }
}
