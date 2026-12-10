<?php

namespace App\Runs;

use App\Models\Run;

/**
 * Answer of GET /api/schedule/should-run: run or not, and why.
 */
final readonly class RunDecision
{
    public function __construct(
        public ?Run $run,
        public string $reason,
    ) {}

    /**
     * @return array{run: bool, run_id: ?int, since: ?string, trigger: ?string, reason: string}
     */
    public function toArray(): array
    {
        return [
            'run' => $this->run !== null,
            'run_id' => $this->run?->id,
            'since' => $this->run?->since?->toIso8601String(),
            'trigger' => $this->run?->trigger->value,
            'reason' => $this->reason,
        ];
    }
}
