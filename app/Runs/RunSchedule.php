<?php

namespace App\Runs;

use App\Models\Setting;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Run times of the settings (decision 0046): five times a day, Monday to
 * Saturday by default. n8n wakes up every 30 minutes and asks whether a run
 * time was reached since the last successful run.
 */
final readonly class RunSchedule
{
    /**
     * @param  list<string>  $times  "HH:MM", sorted
     * @param  list<int>  $days  ISO-8601 day numbers
     */
    public function __construct(
        public array $times,
        public array $days,
    ) {}

    public static function fromSettings(): self
    {
        return new self(Setting::runTimes(), Setting::runDays());
    }

    /**
     * The latest run time reached at $now, or null when none is set or none was reached in the last 8 days.
     */
    public function latestSlot(CarbonInterface $now): ?CarbonImmutable
    {
        $now = CarbonImmutable::instance($now);

        for ($offset = 0; $offset <= 7; $offset++) {
            $day = $now->subDays($offset)->startOfDay();

            if (! in_array($day->dayOfWeekIso, $this->days, true)) {
                continue;
            }

            foreach (array_reverse($this->times) as $time) {
                $slot = $day->setTimeFromTimeString($time);

                if ($slot->lessThanOrEqualTo($now)) {
                    return $slot;
                }
            }
        }

        return null;
    }

    /**
     * The next run time after $now, or null when none is set.
     */
    public function nextSlot(CarbonInterface $now): ?CarbonImmutable
    {
        $now = CarbonImmutable::instance($now);

        for ($offset = 0; $offset <= 7; $offset++) {
            $day = $now->addDays($offset)->startOfDay();

            if (! in_array($day->dayOfWeekIso, $this->days, true)) {
                continue;
            }

            foreach ($this->times as $time) {
                $slot = $day->setTimeFromTimeString($time);

                if ($slot->greaterThan($now)) {
                    return $slot;
                }
            }
        }

        return null;
    }
}
