<?php

namespace App\Ai;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * The gateway refused an AI call: daily cap, monthly budget, or Claude asked
 * to wait. Emmanuel is told (specification, "Coûts"; decision 0063).
 */
final readonly class AiLimitReached
{
    use Dispatchable;

    public function __construct(public string $reason, public string $message) {}
}
