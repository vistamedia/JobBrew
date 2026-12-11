<?php

namespace App\Ai;

use RuntimeException;
use Throwable;

/**
 * The call was sent but gave no usable answer: error of the CLI or of the API,
 * refusal, answer cut by the token limit, timeout, answer without JSON. The
 * text received, if any, is kept in ai_calls.response.
 */
class AiCallFailed extends RuntimeException
{
    public function __construct(string $message, public readonly ?string $raw = null, ?Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
