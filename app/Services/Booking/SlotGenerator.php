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
        $date = $date->startOfDay();
        $today = CarbonImmutable::today();
        if (! $ignoreAdvanceWindow && ($date->lt($today) || $date->gt($today->addDays($this->maxAdvanceDays)))) {
            return collect();
        }

        return $this->scan($business, $service, $staff, $date, $date, $except);
    }

    /**
     * Return all slots on the first bookable day, not just the first start,
     * so the visitor can compare alternatives without a second request.
     *
     * @return Collection<int, Slot>
     */
    public function firstAvailableDay(Business $business, Service $service, ?Staff $staff): Collection
    {
        $today = CarbonImmutable::today();

        return $this->scan($business, $service, $staff, $today, $today->addDays($this->maxAdvanceDays));
    }

    /**
     * Load staff, working hours and blocking intervals once for the window.
     * A single-day lookup and a multi-day suggestion use identical slot rules.
     *
     * @return Collection<int, Slot>
     */
    private function scan(Business $business, Service $service, ?Staff $staff, CarbonImmutable $from, CarbonImmutable $until, ?Appointment $except = null): Collection
    {
        if (! $business->is_active || ! $service->is_active || $service->duration_minutes <= 0) {
            return collect();
        }

        $staffCandidates = $this->staffCandidatesFor($business, $staff);
        if ($staffCandidates->isEmpty()) {
            return collect();
        }

        $windows = WorkingHour::query()
            ->where('business_id', $business->id)
            ->when($from->equalTo($until), fn ($query) => $query->where('weekday', WorkingHour::weekdayFromCarbon($from)))
            ->where(fn ($query) => $query->whereNull('staff_id')->orWhereIn('staff_id', $staffCandidates->pluck('id')))
            ->orderBy('starts_at')
            ->get();
        $overrides = [];
        foreach ($business->schedule_exceptions ?? [] as $rule) {
            $overrides[$rule['date']][$rule['staff_id'] ?? 0] = $rule;
        }
        if ($windows->isEmpty() && $overrides === []) {
            return collect();
        }

        $hours = [];
        foreach ($windows as $window) {
            $hours[$window->weekday][$window->staff_id ?? 0][] = $window;
        }

        $busy = $this->busyIntervals($staffCandidates, $from, $until, $except);
        $earliestStart = CarbonImmutable::now()->addMinutes($this->leadTimeMinutes);
        for ($day = $from; $day->lte($until); $day = $day->addDay()) {
            $schedule = $hours[WorkingHour::weekdayFromCarbon($day)] ?? [];
            $changes = $overrides[$day->toDateString()] ?? [];
            $general = $changes[0] ?? null;
            if ($general !== null) {
                if ($general['kind'] === 'closed') {
                    continue;
                }
                // A special day replaces the regular grid, even on a weekly day off.
                $schedule = [0 => [new WorkingHour([
                    'starts_at' => $general['starts_at'],
                    'ends_at' => $general['ends_at'],
                ])]];
            }
            foreach ($changes as $staffId => $rule) {
                if ($staffId !== 0) {
                    $schedule[$staffId] = [];
                }
            }
            if ($schedule === []) {
                continue;
            }
            $slots = $this->daySlots($day, $service, $staffCandidates, $schedule, $busy[$day->toDateString()] ?? [], $earliestStart);
            if ($slots->isNotEmpty()) {
                return $slots;
            }
        }

        return collect();
    }

    /**
     * @param  Collection<int, Staff>  $staffCandidates
     * @param  array<int, list<WorkingHour>>  $hours
     * @param  array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>  $busy
     * @return Collection<int, Slot>
     */
    private function daySlots(CarbonImmutable $date, Service $service, Collection $staffCandidates, array $hours, array $busy, CarbonImmutable $earliestStart): Collection
    {
        $starts = $staffByStart = [];

        foreach ($staffCandidates as $candidate) {
            foreach ($hours[$candidate->id] ?? $hours[0] ?? [] as $window) {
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
     * Blocking appointments grouped by day and staff id; intervals are half-open.
     *
     * @param  Collection<int, Staff>  $staffCandidates
     * @return array<string, array<int, list<array{0: CarbonImmutable, 1: CarbonImmutable}>>>
     */
    private function busyIntervals(Collection $staffCandidates, CarbonImmutable $from, CarbonImmutable $until, ?Appointment $except = null): array
    {
        $appointments = Appointment::query()
            ->whereIn('staff_id', $staffCandidates->pluck('id'))
            ->blocking()
            ->when($except !== null, fn ($query) => $query->whereKeyNot($except->id))
            ->where('starts_at', '<', $until->addDay())
            ->where('ends_at', '>', $from)
            ->get(['staff_id', 'starts_at', 'ends_at']);

        $busy = [];

        foreach ($appointments as $appointment) {
            $start = CarbonImmutable::parse($appointment->starts_at);
            $end = CarbonImmutable::parse($appointment->ends_at);
            // Include an interval on every affected day, but never outside the lookup window.
            for ($day = $start->startOfDay()->max($from); $day->lt($end) && $day->lte($until); $day = $day->addDay()) {
                $busy[$day->toDateString()][$appointment->staff_id][] = [$start, $end];
            }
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
