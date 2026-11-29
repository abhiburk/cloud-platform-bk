<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain;

use Carbon\CarbonImmutable;

/** Adds working minutes to an instant within a weekly business-hours calendar (one time zone, same hours each day). */
final readonly class BusinessHours
{
    /** @param  list<int>  $days  ISO weekdays */
    public function __construct(private string $timezone, private array $days, private string $start, private string $end) {}

    public function add(CarbonImmutable $from, int $minutes): CarbonImmutable
    {
        if ($this->days === [] || $this->start >= $this->end) {
            return $from->addMinutes($minutes); // no usable calendar: count real time
        }
        $at = $from->setTimezone($this->timezone);
        for ($guard = 0; $minutes > 0 && $guard < 3700; $guard++) {   // ≤ 10 years of days
            [$open, $close] = [$at->setTimeFromTimeString($this->start), $at->setTimeFromTimeString($this->end)];
            if (! in_array($at->dayOfWeekIso, $this->days, true) || $at->greaterThanOrEqualTo($close)) {
                $at = $at->addDay()->setTimeFromTimeString($this->start);

                continue;
            }
            if ($at->lessThan($open)) {
                $at = $open;
            }
            $available = (int) $at->diffInMinutes($close);
            if ($minutes <= $available) {
                return $at->addMinutes($minutes)->utc();
            }
            $minutes -= $available;
            $at = $at->addDay()->setTimeFromTimeString($this->start);
        }

        return $at->utc();
    }
}
