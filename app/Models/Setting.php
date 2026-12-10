<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An application setting: repost thresholds (step 3), run times and days
 * (step 4), notifications, AI driver, budget... (steps 5 and 6). Defaults are
 * inserted by the migrations.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    /** Text similarity, in percent, above which a full text is a repost of a known offer. */
    public const string REPOST_SIMILARITY = 'repost_similarity_threshold';

    /** Days online after which an offer is flagged as old or recycled. */
    public const string RECYCLED_DAYS = 'recycled_offer_days';

    /** Reposts from which an offer is flagged as old or recycled. */
    public const string RECYCLED_REPOSTS = 'recycled_offer_reposts';

    /** Run times, "HH:MM" (decision 0046). */
    public const string RUN_TIMES = 'run_times';

    /** Run days, ISO-8601 numbers: 1 = Monday ... 7 = Sunday (decision 0046). */
    public const string RUN_DAYS = 'run_days';

    public static function valueOf(string $key, mixed $default = null): mixed
    {
        return static::query()->firstWhere('key', $key)?->value ?? $default;
    }

    public static function integer(string $key, int $default): int
    {
        $value = static::valueOf($key);

        return is_numeric($value) ? (int) $value : $default;
    }

    /**
     * Days online and number of reposts beyond which an offer is old or recycled.
     *
     * @return array{0: int, 1: int}
     */
    public static function recycledThresholds(): array
    {
        return [static::integer(self::RECYCLED_DAYS, 60), static::integer(self::RECYCLED_REPOSTS, 3)];
    }

    /**
     * Run times, sorted, valid ones only.
     *
     * @return list<string>
     */
    public static function runTimes(): array
    {
        $times = array_filter((array) static::valueOf(self::RUN_TIMES, []), fn (mixed $time): bool => is_string($time) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time) === 1);
        $times = array_values(array_unique($times));
        sort($times);

        return $times;
    }

    /**
     * Run days, sorted, ISO-8601 numbers.
     *
     * @return list<int>
     */
    public static function runDays(): array
    {
        $days = array_values(array_unique(array_map('intval', array_filter((array) static::valueOf(self::RUN_DAYS, []), 'is_numeric'))));
        $days = array_values(array_filter($days, fn (int $day): bool => $day >= 1 && $day <= 7));
        sort($days);

        return $days;
    }

    public static function put(string $key, mixed $value): void
    {
        static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
    }

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
