<?php

namespace App\N8n;

/**
 * Answer of the run-now webhook: the answer of should-run, passed on by n8n.
 */
final readonly class RunNowResult
{
    public function __construct(
        public bool $started,
        public ?int $runId,
        public string $reason,
    ) {}
}
