<?php

namespace App\Services\Booking;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Working hours and public slot labels are wall times. Appointments are UTC
 * instants. Do not change PHP's timezone, even on long-lived queue workers.
 * Only admit zones without upcoming repeated wall times: the current public
 * slot format has no offset with which to distinguish the two occurrences.
 */
enum BookingClock: string
{
    case Utc = 'UTC';
    case Tehran = 'Asia/Tehran';

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::today($this->value);
    }

    /**
     * The public page and the owner's preview must agree even around midnight.
     *
     * @return array{timezone: string, booking_today: string}
     */
    public function calendarContext(): array
    {
        return [
            'timezone' => $this->value,
            'booking_today' => $this->today()->toDateString(),
        ];
    }

    public function parse(string $wallTime): CarbonImmutable
    {
        return CarbonImmutable::parse($wallTime, $this->value)->setTimezone($this->value);
    }

    public function local(DateTimeInterface|string $instant): CarbonImmutable
    {
        return CarbonImmutable::parse($instant, 'UTC')->setTimezone($this->value);
    }
}
