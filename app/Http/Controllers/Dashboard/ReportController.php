<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Concerns\ResolvesManagedBusiness;
use App\Http\Controllers\Controller;
use App\Models\Appointment;
use App\Models\Business;
use App\Support\CsvCell;
use App\Support\XlsxWriter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\Response as SymfonyResponse;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    use ResolvesManagedBusiness;

    public function index(Request $request): Response
    {
        $business = $this->managedBusiness($request);
        [$from, $to] = $this->resolveRange($request);

        // Every aggregate runs in SQL over the window — the old version
        // hydrated the whole range of appointments to count it in PHP.
        return Inertia::render('dashboard/Reports', [
            'from' => $from->format('Y-m-d'),
            'to' => $to->format('Y-m-d'),
            'stats' => $this->stats($business->id, $from, $to),
            'by_status' => $this->statusBreakdown($business->id, $from, $to),
            'top_services' => $this->topServices($business->id, $from, $to),
            'series' => $this->dailySeries($business->id, $from, $to),
        ]);
    }

    public function export(Request $request): StreamedResponse|SymfonyResponse
    {
        $business = $this->managedBusiness($request);
        [$from, $to] = $this->resolveRange($request);

        if ($request->input('format') === 'excel') {
            return $this->exportExcel($business, $from, $to);
        }

        $filename = 'nobat-report-'.$business->slug.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.csv';

        return response()->streamDownload(function () use ($business, $from, $to) {
            $out = fopen('php://output', 'w');

            // UTF-8 BOM so Excel renders Persian text correctly.
            fwrite($out, "\xEF\xBB\xBF");

            fputcsv($out, [
                __('report.track_code'),
                __('report.customer'),
                __('report.phone'),
                __('report.service'),
                __('report.staff'),
                __('report.starts_at'),
                __('report.status'),
                __('report.amount'),
            ]);

            // Cursor streams rows one at a time — a 90-day export of a busy
            // business never loads its whole history into memory.
            $this->appointmentRows($business->id, $from, $to)
                ->cursor()
                ->each(function (Appointment $appointment) use ($out): void {
                    fputcsv($out, CsvCell::row([
                        $appointment->code,
                        $appointment->customer_name,
                        $appointment->customer_phone,
                        $appointment->service_name,
                        $appointment->staff_name ?? '—',
                        $appointment->starts_at->format('Y-m-d H:i'),
                        $appointment->localizedStatusLabel(),
                        $appointment->service_price,
                    ]));
                });

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Build the xlsx workbook for the requested range — same rows and
     * header as the CSV export, but as a real Excel file.
     */
    private function exportExcel(Business $business, CarbonImmutable $from, CarbonImmutable $to): SymfonyResponse
    {
        $rows = $this->appointmentRows($business->id, $from, $to)
            ->get()
            ->map(fn (Appointment $appointment) => [
                $appointment->code,
                $appointment->customer_name,
                $appointment->customer_phone,
                $appointment->service_name,
                $appointment->staff_name ?? '—',
                $appointment->starts_at->format('Y-m-d H:i'),
                $appointment->localizedStatusLabel(),
                (int) $appointment->service_price,
            ])
            ->all();

        $content = XlsxWriter::make(__('report.title'), [
            __('report.track_code'),
            __('report.customer'),
            __('report.phone'),
            __('report.service'),
            __('report.staff'),
            __('report.starts_at'),
            __('report.status'),
            __('report.amount'),
        ], $rows);

        $filename = 'nobat-report-'.$business->slug.'-'.$from->format('Ymd').'-'.$to->format('Ymd').'.xlsx';

        return response($content, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Aggregate stats of the window in one grouped query. Revenue counts
     * the raw service price of completed appointments, exactly like the
     * export rows do.
     *
     * @return array{total: int, completed: int, cancelled: int, revenue: int}
     */
    private function stats(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $row = $this->windowQuery($businessId, $from, $to)
            ->selectRaw('count(*) as total')
            ->selectRaw('sum(case when appointments.status = ? then 1 else 0 end) as completed', [Appointment::STATUS_COMPLETED])
            ->selectRaw('sum(case when appointments.status = ? then 1 else 0 end) as cancelled', [Appointment::STATUS_CANCELLED])
            ->selectRaw('coalesce(sum(case when appointments.status = ? then services.price else 0 end), 0) as revenue', [Appointment::STATUS_COMPLETED])
            ->first();

        return [
            'total' => (int) $row->total,
            'completed' => (int) $row->completed,
            'cancelled' => (int) $row->cancelled,
            'revenue' => (int) $row->revenue,
        ];
    }

    /**
     * @return list<array{date: string, count: int}>
     */
    private function dailySeries(int $businessId, CarbonImmutable $from, CarbonImmutable $to): array
    {
        $byDay = $this->windowQuery($businessId, $from, $to)
            ->selectRaw('date(appointments.starts_at) as day')
            ->selectRaw('count(*) as total')
            ->groupBy('day')
            ->pluck('total', 'day');

        $series = [];
        for ($date = $from->copy(); $date->lte($to); $date = $date->addDay()) {
            $series[] = [
                'date' => $date->format('Y-m-d'),
                'count' => (int) $byDay->get($date->format('Y-m-d'), 0),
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
        return $this->windowQuery($businessId, $from, $to)
            ->selectRaw('services.name as name')
            ->selectRaw('count(*) as total')
            ->selectRaw('coalesce(sum(case when appointments.status = ? then services.price else 0 end), 0) as revenue', [Appointment::STATUS_COMPLETED])
            ->groupBy('services.name')
            ->orderByDesc('total')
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

    private function windowQuery(int $businessId, CarbonImmutable $from, CarbonImmutable $to): QueryBuilder
    {
        return DB::table('appointments')
            ->where('appointments.business_id', $businessId)
            ->whereBetween('appointments.starts_at', [$from->startOfDay(), $to->endOfDay()])
            ->join('services', 'services.id', '=', 'appointments.service_id');
    }

    /**
     * Appointments of one business in the range, enriched with the service
     * name/price and staff name via joins — the CSV export streams this
     * through a cursor, so eager loading is not an option and the joined
     * columns ride along instead.
     *
     * @return Builder<Appointment>
     */
    private function appointmentRows(int $businessId, CarbonImmutable $from, CarbonImmutable $to): Builder
    {
        return Appointment::query()
            ->where('appointments.business_id', $businessId)
            ->whereBetween('appointments.starts_at', [$from->startOfDay(), $to->endOfDay()])
            ->leftJoin('staff', 'staff.id', '=', 'appointments.staff_id')
            ->join('services', 'services.id', '=', 'appointments.service_id')
            ->select('appointments.*', 'services.name as service_name', 'services.price as service_price', 'staff.name as staff_name')
            ->orderBy('appointments.starts_at');
    }

    /**
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    private function resolveRange(Request $request): array
    {
        $from = CarbonImmutable::parse($request->input('from', now()->subDays(29)->format('Y-m-d')));
        $to = CarbonImmutable::parse($request->input('to', now()->format('Y-m-d')));

        if ($to->lt($from)) {
            [$from, $to] = [$to, $from];
        }

        return [$from, $to];
    }
}
