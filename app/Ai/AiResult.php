<?php

namespace App\Ai;

use App\Models\AiCall;

/**
 * A usable answer: the call that gave it (a new one, or an earlier call with
 * the same fingerprint) and the JSON object decoded.
 */
final readonly class AiResult
{
    /**
     * @param  array<string, mixed>  $data
     */
    public function __construct(
        public AiCall $call,
        public array $data,
        public bool $fromCache = false,
    ) {}
}
