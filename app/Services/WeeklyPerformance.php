<?php

namespace App\Services;

use App\Models\Appointment;
use App\Models\Business;
use App\Models\WorkingHour;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class WeeklyPerformance
{
    /** @return list<array<string, int|float|string|null>> */
    public function compare(Business $business, CarbonImmutable $today): array
    {
        $end = $today->startOfWeek(CarbonInterface::SATURDAY);
        $team = $business->activeStaff()->pluck('id')->all();
        $hours = [];
        foreach ($business->workingHours()->get() as $row) {
            $hours[$row->weekday][$row->staff_id ?? 0][] = [$row->starts_at->format('H:i'), $row->ends_at->format('H:i')];
        }
        $changes = [];
        foreach ($business->getAttribute('schedule_exceptions') ?? [] as $rule) {
            $changes[$rule['date']][$rule['staff_id'] ?? 0] = $rule;
        }

        $summaries = [];
        foreach ([$end->subWeek(), $end->subWeeks(2)] as $start) {
            $until = $start->addWeek();
            $completed = $missed = $value = $capacity = $used = 0;
            $visits = [];
            $query = DB::table('appointments as a')
                ->join('services as s', 's.id', '=', 'a.service_id')
                ->where('a.business_id', $business->id)->where('s.business_id', $business->id)
                ->where('a.starts_at', '>=', $start)->where('a.starts_at', '<', $until)
                ->whereIn('a.status', [Appointment::STATUS_COMPLETED, Appointment::STATUS_NO_SHOW]);
            $returning = (clone $query)->where('a.status', Appointment::STATUS_COMPLETED)
                ->whereExists(function ($past) use ($business, $start) {
                    $past->selectRaw('1')->from('appointments as prior')
                        ->where('prior.business_id', $business->id)->where('prior.status', Appointment::STATUS_COMPLETED)
                        ->whereColumn('prior.customer_phone', 'a.customer_phone')->where('prior.starts_at', '<', $start);
                })->distinct()->count('a.customer_phone');

            foreach ($query->select(['a.status', 'a.starts_at', 'a.ends_at', 'a.staff_id', 's.price', 'a.discount_amount'])->cursor() as $row) {
                if ($row->status === Appointment::STATUS_NO_SHOW) {
                    $missed++;

                    continue;
                }
                $completed++;
                $value += max(0, (int) $row->price - (int) $row->discount_amount);
                $from = CarbonImmutable::parse($row->starts_at);
                $visits[$from->toDateString()][$row->staff_id][] = [$from->timestamp, CarbonImmutable::parse($row->ends_at)->timestamp];
            }

            // A historical roster is not available. Estimate against current weekly
            // shifts, applying dated closures, replacements and leave when present.
            for ($day = $start; $day->lt($until); $day = $day->addDay()) {
                $date = $day->toDateString();
                $override = $changes[$date][0] ?? null;
                if (($override['kind'] ?? null) === 'closed') {
                    continue;
                }
                $shifts = $hours[WorkingHour::weekdayFromCarbon($day)] ?? [];
                foreach ($team as $staffId) {
                    if (isset($changes[$date][$staffId])) {
                        continue;
                    }
                    $windows = $override ? [[$override['starts_at'], $override['ends_at']]] : ($shifts[$staffId] ?? $shifts[0] ?? []);
                    $ranges = [];
                    foreach ($windows as [$open, $close]) {
                        $ranges[] = [$day->setTimeFromTimeString($open)->timestamp, $day->setTimeFromTimeString($close)->timestamp];
                    }
                    $booked = $this->union($visits[$date][$staffId] ?? []);
                    foreach ($this->union($ranges) as [$left, $right]) {
                        $capacity += $right - $left;
                        foreach ($booked as [$a, $b]) {
                            $used += max(0, min($right, $b) - max($left, $a));
                        }
                    }
                }
            }

            $summaries[] = [
                'start' => $start->toDateString(),
                'end' => $until->subDay()->toDateString(),
                'completed' => $completed,
                'missed' => $missed,
                'returning' => $returning,
                'value' => $value,
                'capacity_minutes' => intdiv($capacity, 60),
                'used_minutes' => intdiv($used, 60),
                'use_percent' => $capacity > 0 ? round(100 * $used / $capacity, 1) : null,
            ];
        }

        return $summaries;
    }

    /**
     * @param  list<array{int, int}>  $ranges
     * @return list<array{int, int}>
     */
    private function union(array $ranges): array
    {
        sort($ranges);
        $result = [];
        foreach ($ranges as [$start, $end]) {
            if ($end <= $start) {
                continue;
            }
            $last = array_key_last($result);
            if ($last !== null && $result[$last][1] >= $start) {
                $result[$last][1] = max($end, $result[$last][1]);
            } else {
                $result[] = [$start, $end];
            }
        }

        return $result;
    }
}
