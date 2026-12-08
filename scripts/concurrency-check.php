<?php

/**
 * Concurrency check against a real database server.
 *
 * Launches independent PHP processes that hit the same booking slot and the
 * same single-use discount code at the same instant, then asserts the
 * invariants the booking service promises:
 *   - one slot of one staff member is reserved exactly once;
 *   - a capped discount code is never redeemed past its limit.
 *
 * Usage: php scripts/concurrency-check.php [workers=12]
 *
 * DESTRUCTIVE: runs migrate:fresh on the configured connection. It refuses
 * production, SQLite (single-writer, cannot exercise row locks) and any
 * database whose name does not contain "test".
 */

use App\Models\Appointment;
use App\Models\Business;
use App\Models\DiscountCode;
use App\Models\DiscountRedemption;
use App\Models\User;
use App\Models\WorkingHour;
use App\Services\Booking\BookingService;
use App\Services\Discount\DiscountService;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;

require __DIR__.'/../vendor/autoload.php';

$app = require __DIR__.'/../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$options = getopt('', ['worker:', 'at:', 'slot:', 'phone:']);

if (isset($options['worker'])) {
    exit(runWorker($options));
}

$workers = max(2, (int) ($argv[1] ?? 12));
$connection = DB::connection();
$database = (string) $connection->getDatabaseName();

if (app()->isProduction() || $connection->getDriverName() === 'sqlite' || ! str_contains(strtolower($database), 'test')) {
    fwrite(STDERR, "Refusing to run: needs a disposable non-SQLite database whose name contains 'test' outside production.\n");
    exit(2);
}

Artisan::call('migrate:fresh', ['--force' => true, '--seed' => true, '--seeder' => 'Database\Seeders\RolesAndPermissionsSeeder']);

$owner = User::factory()->create();
$business = $owner->ownedBusinesses()->create(['name' => 'Race Clinic', 'slug' => 'race-clinic', 'phone' => '02100000000', 'is_active' => true]);
$business->services()->create(['name' => 'Visit', 'duration_minutes' => 60, 'price' => 500_000, 'is_active' => true]);
$business->staff()->create(['name' => 'Dr. Race', 'is_active' => true]);
foreach (range(WorkingHour::SATURDAY, WorkingHour::FRIDAY) as $weekday) {
    $business->workingHours()->create(['weekday' => $weekday, 'starts_at' => '08:00', 'ends_at' => '20:00']);
}
$business->discountCodes()->create(['code' => 'ONLYONE', 'type' => DiscountCode::TYPE_PERCENT, 'value' => 10, 'max_uses' => 1, 'is_active' => true]);

$day = CarbonImmutable::tomorrow();
$failures = [];

// Scenario 1: every worker wants 10:00 with the same staff member.
$results = launch($workers, fn (int $i) => ['--worker=slot', '--slot='.$day->setTime(10, 0)->format('Y-m-d\TH:i:s'), '--phone='.sprintf('0912%07d', $i)]);
$booked = Appointment::query()->where('starts_at', $day->setTime(10, 0))->blocking()->count();
report('same slot', $results, $booked === 1 && count(array_filter($results, fn ($r) => $r === 'booked')) === 1, $failures, "{$booked} appointment(s) hold the slot");

// Scenario 2: every worker books a different free slot with the one-use code.
$results = launch(min($workers, 9), fn (int $i) => ['--worker=discount', '--slot='.$day->setTime(11 + $i, 0)->format('Y-m-d\TH:i:s'), '--phone='.sprintf('0935%07d', $i)]);
$used = (int) DiscountCode::query()->where('code', 'ONLYONE')->value('used_count');
$redemptions = DiscountRedemption::query()->count();
report('one-use discount', $results, $used === 1 && $redemptions === 1, $failures, "used_count={$used}, redemptions={$redemptions}");

exit($failures === [] ? 0 : 1);

/**
 * @param  callable(int): list<string>  $argsFor
 * @return list<string>
 */
function launch(int $count, callable $argsFor): array
{
    $at = sprintf('%.3f', microtime(true) + 3);
    $processes = [];

    for ($i = 0; $i < $count; $i++) {
        $command = array_merge([PHP_BINARY, __FILE__, '--at='.$at], $argsFor($i));
        $processes[] = proc_open($command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        $outputs[$i] = $pipes;
    }

    $results = [];
    foreach ($processes as $i => $process) {
        $results[] = trim((string) stream_get_contents($outputs[$i][1])) ?: 'crashed: '.trim((string) stream_get_contents($outputs[$i][2]));
        proc_close($process);
    }

    return $results;
}

/**
 * @param  list<string>  $results
 * @param  list<string>  $failures
 */
function report(string $scenario, array $results, bool $ok, array &$failures, string $detail): void
{
    $summary = array_count_values($results);
    ksort($summary);
    printf("%-18s %s  %s  %s\n", $scenario, $ok ? 'PASS' : 'FAIL', json_encode($summary), $detail);

    if (! $ok) {
        $failures[] = $scenario;
    }
}

/**
 * @param  array<string, string>  $options
 */
function runWorker(array $options): int
{
    $business = Business::query()->where('slug', 'race-clinic')->firstOrFail();
    $service = $business->services()->firstOrFail();
    $staff = $business->staff()->firstOrFail();
    $discount = $options['worker'] === 'discount'
        ? app(DiscountService::class)->resolve($business, 'ONLYONE', (int) $service->price, $options['phone'])
        : null;

    // Barrier: all workers start reserving at the same instant.
    time_sleep_until((float) $options['at']);

    try {
        app(BookingService::class)->reserve(
            business: $business,
            service: $service,
            staff: $staff,
            customerName: 'Racer',
            customerPhone: $options['phone'],
            startsAt: CarbonImmutable::parse($options['slot']),
            discount: $discount,
        );
        echo 'booked';
    } catch (Throwable $exception) {
        echo 'rejected:'.class_basename($exception);
    }

    return 0;
}
