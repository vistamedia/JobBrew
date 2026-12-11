<?php

namespace App\Ai;

use App\Enums\AiDriver;
use App\Models\AiCall;
use Carbon\CarbonInterface;

/**
 * Limits of the specification ("Coûts"): with anthropic_api, a monthly budget
 * in euros; with claude_code, a cap of calls per day, which protects the
 * subscription limits shared with Emmanuel's usual use of Claude (decision
 * 0057). Every call counts, whatever its outcome: it was sent.
 */
final class AiLimits
{
    /**
     * Calls of the claude_code driver since midnight.
     */
    public function callsToday(?CarbonInterface $now = null): int
    {
        return AiCall::query()
            ->where('driver', AiDriver::ClaudeCode)
            ->where('created_at', '>=', ($now ?? now())->copy()->startOfDay())
            ->count();
    }

    /**
     * Estimated cost of the calls of the anthropic_api driver since the first of the month, in euros.
     */
    public function spentThisMonth(?CarbonInterface $now = null): float
    {
        return (float) AiCall::query()
            ->where('driver', AiDriver::AnthropicApi)
            ->where('created_at', '>=', ($now ?? now())->copy()->startOfMonth())
            ->sum('cost_eur');
    }

    /**
     * @throws AiUnavailable when the limit of the driver is reached
     */
    public function check(AiSettings $settings): void
    {
        $reason = $this->reached($settings);

        if ($reason !== null) {
            throw new AiUnavailable($reason, $this->message($settings, $reason));
        }
    }

    /**
     * The limit reached by the driver of the settings, if any.
     */
    public function reached(AiSettings $settings): ?string
    {
        return match ($settings->driver) {
            AiDriver::ClaudeCode => $this->callsToday() >= $settings->dailyCallCap ? AiUnavailable::DAILY_CAP : null,
            AiDriver::AnthropicApi => $this->spentThisMonth() >= $settings->monthlyBudgetEur ? AiUnavailable::MONTHLY_BUDGET : null,
        };
    }

    public function message(AiSettings $settings, string $reason): string
    {
        return match ($reason) {
            AiUnavailable::DAILY_CAP => sprintf('Plafond de %d appels à Claude par jour atteint : les analyses reprennent demain, ou dès que le plafond est relevé dans « Paramètres ».', $settings->dailyCallCap),
            AiUnavailable::MONTHLY_BUDGET => sprintf('Budget mensuel de %s € atteint pour l\'API Anthropic : les analyses reprennent le mois prochain, ou dès que le budget est relevé dans « Paramètres ».', number_format($settings->monthlyBudgetEur, 2, ',', ' ')),
            default => $reason,
        };
    }
}
