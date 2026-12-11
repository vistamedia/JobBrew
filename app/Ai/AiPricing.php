<?php

namespace App\Ai;

/**
 * Estimated cost of a call, from its tokens and the public price of the model
 * (config "jobbrew.ai.models", in US dollars per million tokens), converted to
 * euros at the rate of the configuration. With the claude_code driver the call
 * is covered by the subscription: the estimate shows what it would cost with
 * the API.
 */
final class AiPricing
{
    /**
     * @return array{usd: ?float, eur: ?float}
     */
    public static function cost(AiAnswer $answer, string $requestedModel): array
    {
        $models = AiSettings::models();
        $price = $models[$answer->model] ?? $models[$requestedModel] ?? null;

        $usd = match (true) {
            $price !== null && $answer->inputTokens !== null && $answer->outputTokens !== null => (
                $answer->inputTokens * $price['input']
                + $answer->outputTokens * $price['output']
                + ($answer->cacheReadTokens ?? 0) * $price['cache_read']
                + ($answer->cacheWriteTokens ?? 0) * $price['cache_write']
            ) / 1_000_000,
            default => $answer->reportedCostUsd,
        };

        return [
            'usd' => $usd === null ? null : round($usd, 4),
            'eur' => $usd === null ? null : round($usd * (float) config('jobbrew.ai.usd_to_eur'), 4),
        ];
    }
}
