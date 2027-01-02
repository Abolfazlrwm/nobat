<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Payment;
use App\Models\Refund;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

class AnalyticsController extends Controller
{
    use ResolvesManagedBusiness;

    private const RANGES = [7, 30, 90];

    public function index(Request $request): Response
    {
        $business = $this->managedBusiness($request, $request->filled('business_id') ? (int) $request->input('business_id') : null);

        $days = in_array((int) $request->input('days'), self::RANGES, true) ? (int) $request->input('days') : 30;

        $to = CarbonImmutable::today();
        $from = $to->subDays($days - 1);

        $totals = $this->windowTotals($business->id, $from, $to);
        [$prevBookings, $prevRevenue] = $this->previousTotals($business->id, $from, $days);

        $avgRating = $business->reviews()
            ->where('is_approved', true)
            ->whereBetween('created_at', [$from->startOfDay(), $to->endOfDay()])
            ->avg('rating');

        return Inertia::render('dashboard/Analytics', [
            'business_id' => $business->id,
            'staff_revenue' => $this->staffRevenue($business->id, $from, $to),
            'days' => $days,
            'stats' => [
                'revenue' => $totals['revenue'],
                'bookings' => $totals['bookings'],
                'completed' => $totals['completed'],
                'cancelled' => $totals['cancelled'],
                'completion_rate' => $totals['bookings'] > 0 ? round($totals['completed'] / $totals['bookings'] * 100, 1) : 0.0,
                'cancellation_rate' => $totals['bookings'] > 0 ? round($totals['cancelled'] / $totals['bookings'] * 100, 1) : 0.0,
                'avg_ticket' => $totals['completed'] > 0 ? (int) round($totals['revenue'] / $totals['completed']) : null,
                'unique_customers' => $totals['unique_customers'],
                'avg_rating' => $avgRating !== null ? round((float) $avgRating, 1) : null,
                'revenue_delta' => $this->deltaPercent($totals['revenue'], $prevRevenue),
                'bookings_delta' => $this->deltaPercent($totals['bookings'], $prevBookings),
            ],
            'series' => $this->dailySeries($business->id, $from, $to),
            'by_status' => $this->statusBreakdown($business->id, $from, $to),
            'top_services' => $this->topServices($business->id, $from, $to),
            'peak_hours' => $this->peakHours($business->id, $from, $to),
            'heatmap' => $this->heatMap($business->id, $from, $to),
        ]);
    }

    /**
     * Every aggregate on this page runs in SQL over the window instead of
     * hydrating 90 days of appointments into memory. The discount rides in
     * as a correlated scalar subquery, so revenue matches the booking-time
     * math (service price minus granted discount) without a second query
     * or a row-duplicating join.
     */
    private function discountAmountSql(): string
    {
        return '(select coalesce(sum(dr.amount), 0) from discount_redemptions dr where dr.appointment_id = appointments.id)';
    }

    private function windowQuery(int $businessId, CarbonImmutable $from, CarbonImmutable $to): QueryBuilder
    {
        return DB::table('appointments')
            ->where('appointments.business_id', $businessId)
            ->whereBetween('appointments.starts_at', [$from->startOfDay(), $to->endOfDay()])
            ->join('services', 'services.id', '=', 'appointments.service_id');
    }

    /**
     * Keep payment attempts and refunds out of the appointment count. Each scalar
     * is scoped by the parent appointment, itself scoped to this business.
     *
     * @return list<array{id: int, name: string, visits: int, value: int, online: int}>
     */
    private function staffRevenue(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $discount = $this->discountAmountSql();
        $settled = 'select coalesce(sum(p.amount - (select coalesce(sum(r.amount), 0) from refunds r
            where r.payment_id = p.id and r.status = ?)), 0) from payments p
            where p.appointment_id = appointments.id and p.status = ?';

        return $this->windowQuery($businessId, $from, $to)
            ->join('staff', 'staff.id', '=', 'appointments.staff_id')
            ->where('staff.business_id', $businessId)->where('services.business_id', $businessId)
            ->where('appointments.status', Appointment::STATUS_COMPLETED)
            ->select(['staff.id', 'staff.name'])
            ->selectRaw('count(*) as visits')
            ->selectRaw("sum(cast(services.price as decimal(20, 0)) - {$discount}) as service_value")
            ->selectRaw("sum(({$settled})) as online", [Refund::STATUS_SUCCEEDED, Payment::STATUS_PAID])
            ->groupBy('staff.id', 'staff.name')->orderByDesc('service_value')->orderBy('staff.id')
            ->get()->map(fn (object $row): array => [
                'id' => (int) $row->id,
                'name' => $row->name,
                'visits' => (int) $row->visits,
                'value' => (int) $row->service_value,
                'online' => (int) $row->online,
            ])->values()->all();
    }

    /**
     * Headline numbers of the window: booking volume, completion counts,
     * discount-aware completed revenue and distinct customers.
     *
     * @return array{bookings: int, completed: int, cancelled: int, revenue: int, unique_customers: int}
     */
    private function windowTotals(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $discount = $this->discountAmountSql();

        $row = $this->windowQuery($businessId, $from, $to)
            ->selectRaw('count(*) as bookings')
            ->selectRaw('sum(case when appointments.status = ? then 1 else 0 end) as completed', [Appointment::STATUS_COMPLETED])
            ->selectRaw('sum(case when appointments.status = ? then 1 else 0 end) as cancelled', [Appointment::STATUS_CANCELLED])
            ->selectRaw("coalesce(sum(case when appointments.status = ? then services.price - {$discount} else 0 end), 0) as revenue", [Appointment::STATUS_COMPLETED])
            ->selectRaw('count(distinct appointments.customer_phone) as unique_customers')
            ->first();

        return [
            'bookings' => (int) $row->bookings,
            'completed' => (int) $row->completed,
            'cancelled' => (int) $row->cancelled,
            'revenue' => (int) $row->revenue,
            'unique_customers' => (int) $row->unique_customers,
        ];
    }

    /**
     * Per-day booking counts and revenue across the window, zero-filled
     * for every day without bookings.
     *
     * @return list<array{date: string, count: int, revenue: int}>
     */
    private function dailySeries(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $discount = $this->discountAmountSql();

        $byDay = $this->windowQuery($businessId, $from, $to)
            ->selectRaw('date(appointments.starts_at) as day')
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when appointments.status = ? then services.price - {$discount} else 0 end), 0) as revenue", [Appointment::STATUS_COMPLETED])
            ->groupBy('day')
            ->get()
            ->keyBy('day');

        $series = [];
        for ($date = $from; $date->lte($to); $date = $date->addDay()) {
            $day = $byDay->get($date->format('Y-m-d'));

            $series[] = [
                'date' => $date->format('Y-m-d'),
                'count' => $day !== null ? (int) $day->total : 0,
                'revenue' => $day !== null ? (int) $day->revenue : 0,
            ];
        }

        return $series;
    }

    /**
     * @return list<array{status: string, label: string, count: int}>
     */
    private function statusBreakdown(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->windowQuery($businessId, $from, $to)
            ->selectRaw('appointments.status, count(*) as total')
            ->groupBy('appointments.status')
            ->orderByDesc('total')
            ->get()
            ->map(fn (object $row): array => [
                'status' => $row->status,
                'label' => Appointment::STATUS_LABELS[$row->status] ?? $row->status,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{name: string, count: int, revenue: int}>
     */
    private function topServices(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $discount = $this->discountAmountSql();

        return $this->windowQuery($businessId, $from, $to)
            ->selectRaw('services.name as name')
            ->selectRaw('count(*) as total')
            ->selectRaw("coalesce(sum(case when appointments.status = ? then services.price - {$discount} else 0 end), 0) as revenue", [Appointment::STATUS_COMPLETED])
            ->groupBy('services.name')
            ->orderByDesc('revenue')
            // Ties keep first-appearance order, like the collection sort did.
            ->orderByRaw('min(appointments.starts_at) asc')
            ->limit(5)
            ->get()
            ->map(fn (object $row): array => [
                'name' => $row->name,
                'count' => (int) $row->total,
                'revenue' => (int) $row->revenue,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{hour: int, count: int}>
     */
    private function peakHours(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->windowQuery($businessId, $from, $to)
            ->selectRaw($this->hourExpression().' as hour')
            ->selectRaw('count(*) as total')
            ->groupBy('hour')
            ->orderByDesc('total')
            ->orderBy('hour')
            ->limit(5)
            ->get()
            ->map(fn (object $row): array => [
                'hour' => (int) $row->hour,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    /**
     * @return list<array{weekday: int, hour: int, count: int}>
     */
    private function heatMap(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        return $this->windowQuery($businessId, $from, $to)
            ->selectRaw($this->weekdayExpression().' as weekday')
            ->selectRaw($this->hourExpression().' as hour')
            ->selectRaw('count(*) as total')
            ->groupBy('weekday', 'hour')
            ->orderBy('weekday')
            ->orderBy('hour')
            ->get()
            ->map(fn (object $row): array => [
                'weekday' => (int) $row->weekday,
                'hour' => (int) $row->hour,
                'count' => (int) $row->total,
            ])
            ->values()
            ->all();
    }

    /**
     * Hours are extracted in SQL because both supported engines agree on
     * HOUR() (MySQL) and strftime('%H') (SQLite).
     */
    private function hourExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "cast(strftime('%H', appointments.starts_at) as integer)"
            : 'hour(appointments.starts_at)';
    }

    /**
     * The Nobat weekday runs 0 = Saturday .. 6 = Friday, like
     * WorkingHour::weekdayFromCarbon. SQLite's %w and MySQL's DAYOFWEEK
     * both start counting on Sunday, so the same (w + 1) % 7 mapping
     * applies to each.
     */
    private function weekdayExpression(): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "cast((strftime('%w', appointments.starts_at) + 1) % 7 as integer)"
            : '(dayofweek(appointments.starts_at) % 7)';
    }

    /**
     * Bookings and discount-aware revenue of the window right before the
     * active range — the baseline the deltas compare against.
     *
     * @return array{0: int, 1: int}
     */
    private function previousTotals(int $businessId, CarbonImmutable $from, int $days): array
    {
        $discount = $this->discountAmountSql();

        $row = DB::table('appointments')
            ->where('appointments.business_id', $businessId)
            ->whereBetween('appointments.starts_at', [
                $from->subDays($days)->startOfDay(),
                $from->subDay()->endOfDay(),
            ])
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->where('appointments.status', Appointment::STATUS_COMPLETED)
            ->selectRaw('count(*) as bookings')
            ->selectRaw("coalesce(sum(services.price - {$discount}), 0) as revenue")
            ->first();

        return [(int) $row->bookings, (int) $row->revenue];
    }

    /**
     * Percentage change of the current period over the previous one;
     * null when there is no baseline to compare with.
     */
    private function deltaPercent(int $current, int $previous): ?float
    {
        if ($previous <= 0) {
            return null;
        }

        return round(($current - $previous) / $previous * 100, 1);
    }
}
