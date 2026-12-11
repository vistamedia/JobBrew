<?php

namespace App\Ai;

use RuntimeException;

/**
 * Nothing can be sent for now: the driver is not configured, the daily cap or
 * the monthly budget is reached, or Claude asks to wait (usage limit of the
 * subscription, rate limit, overload). The work stays pending and is taken up
 * again later (decision 0057); it is never counted as a failed analysis.
 */
final class AiUnavailable extends RuntimeException
{
    public const string NOT_CONFIGURED = 'not_configured';

    public const string DAILY_CAP = 'daily_cap';

    public const string MONTHLY_BUDGET = 'monthly_budget';

    public const string RATE_LIMITED = 'rate_limited';

    public function __construct(public readonly string $reason, string $message)
    {
        parent::__construct($message);
    }

    /** Whether the wait ends by itself (a new day, a new month, the end of a rate limit). */
    public function isTemporary(): bool
    {
        return $this->reason !== self::NOT_CONFIGURED;
    }
}
