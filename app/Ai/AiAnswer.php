<?php

namespace App\Ai;

/**
 * The model's answer, whatever the driver: the JSON object decoded, the text
 * as received (kept in ai_calls.response), the model that answered, tokens and
 * the cost the driver reported, if any.
 */
final readonly class AiAnswer
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public array $data,
        public string $raw,
        public string $model,
        public ?int $inputTokens = null,
        public ?int $outputTokens = null,
        public ?int $cacheReadTokens = null,
        public ?int $cacheWriteTokens = null,
        /** Cost estimated by the driver itself (Claude Code reports one); otherwise computed from the tokens. */
        public ?float $reportedCostUsd = null,
    ) {}
}
