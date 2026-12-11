<?php

namespace App\Ai;

use App\Enums\AiDriver;

/**
 * An AI driver (specification, "Mise en œuvre"): claude_code calls the official
 * Claude Code CLI with Emmanuel's subscription token, anthropic_api calls the
 * API with a key billed per use. OfferAnalyzer and the AI fallback of the alert
 * e-mails only see this interface; the tests use a fake client, without network.
 */
interface AiClient
{
    public function driver(): AiDriver;

    /**
     * Whether the token or the key the driver needs is set; an unconfigured driver sends nothing.
     */
    public function isConfigured(): bool;

    /**
     * Sends the request and returns the JSON answer, decoded.
     *
     * @throws AiUnavailable when Claude asks to wait (usage limit, rate limit, overload)
     * @throws AiCallFailed when the call gives no usable answer
     */
    public function complete(AiRequest $request, AiSettings $settings): AiAnswer;
}
