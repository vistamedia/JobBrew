<?php

namespace App\Ai;

use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Models\AiCall;
use Carbon\CarbonInterface;

/**
 * Consumption of the month, shown in "Paramètres" (specification): calls,
 * tokens and estimated cost, the budget of the API driver and the daily cap of
 * the subscription driver.
 */
final class AiUsage
{
    public function __construct(private readonly AiLimits $limits) {}

    /**
     * Counters of the month, label => value, in display order.
     *
     * @return array<string, string>
     */
    public function summary(AiSettings $settings, ?CarbonInterface $now = null): array
    {
        $now ??= now();
        $calls = AiCall::query()->where('created_at', '>=', $now->copy()->startOfMonth());
        $purposes = (clone $calls)->selectRaw('purpose, COUNT(*) AS total')->groupBy('purpose')->pluck('total', 'purpose');
        $tokens = (int) (clone $calls)->selectRaw('COALESCE(SUM(COALESCE(input_tokens, 0) + COALESCE(output_tokens, 0) + COALESCE(cache_read_tokens, 0) + COALESCE(cache_write_tokens, 0)), 0) AS total')->value('total');
        $cost = (float) (clone $calls)->sum('cost_eur');
        $euros = fn (float $amount): string => number_format($amount, 2, ',', ' ').' €';

        return [
            'Appels à Claude ce mois-ci' => (string) (clone $calls)->count(),
            'dont analyses d\'offres' => (string) (int) ($purposes[AiPurpose::OfferAnalysis->value] ?? 0),
            'dont e-mails lus par l\'IA' => (string) (int) ($purposes[AiPurpose::AlertExtraction->value] ?? 0),
            'dont dossiers et lettres' => (string) ((int) ($purposes[AiPurpose::ResponseDossier->value] ?? 0) + (int) ($purposes[AiPurpose::LetterRegeneration->value] ?? 0)),
            'Jetons ce mois-ci' => number_format($tokens, 0, ',', ' '),
            'Coût estimé, tous pilotes' => $euros($cost),
            'API : dépensé sur le budget' => $euros($this->limits->spentThisMonth($now)).' / '.$euros($settings->monthlyBudgetEur),
            'Abonnement : appels aujourd\'hui' => $this->limits->callsToday($now).' / '.$settings->dailyCallCap,
        ];
    }

    /**
     * Whether the token or the key of each driver is set in .env.
     *
     * @return array<string, bool>
     */
    public static function credentials(AiClients $clients): array
    {
        return [
            AiDriver::ClaudeCode->getLabel() => $clients->for(AiDriver::ClaudeCode)->isConfigured(),
            AiDriver::AnthropicApi->getLabel() => $clients->for(AiDriver::AnthropicApi)->isConfigured(),
        ];
    }
}
