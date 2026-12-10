<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * An application setting: repost thresholds (step 3), run times, notifications,
 * AI driver, budget... (steps 4 to 6). Defaults are inserted by the migrations.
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
