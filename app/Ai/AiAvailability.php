<?php

namespace App\Ai;

use App\Enums\AiDriver;
use Illuminate\Support\Facades\Cache;

/**
 * Whether an AI call could go out now, and why not: driver not configured,
 * daily cap or monthly budget reached, pause asked by Claude. Shown on the
 * offer list and in "Paramètres", so Emmanuel knows why offers wait
 * (specification: "les appels s'arrêtent et Emmanuel est prévenu").
 */
final class AiAvailability
{
    public function __construct(
        private readonly AiClients $clients,
        private readonly AiLimits $limits,
    ) {}

    /**
     * Why no call can go out now, in French; null when calls can go out.
     */
    public function blocker(?AiSettings $settings = null): ?string
    {
        $settings ??= AiSettings::current();

        if (! $this->clients->for($settings->driver)->isConfigured()) {
            return self::notConfigured($settings->driver);
        }

        $reason = $this->limits->reached($settings);

        if ($reason !== null) {
            return $this->limits->message($settings, $reason);
        }

        $pausedUntil = Cache::get(AiGateway::PAUSE_KEY);

        if (is_string($pausedUntil) && now()->lt($pausedUntil)) {
            return 'Claude a demandé d\'attendre (limite d\'utilisation de l\'abonnement, ou trop de requêtes) : reprise après '.now()->parse($pausedUntil)->format('H:i').'.';
        }

        return null;
    }

    public static function notConfigured(AiDriver $driver): string
    {
        return $driver === AiDriver::ClaudeCode
            ? 'Le pilote « Claude Code » n\'a pas de jeton : placez celui de « claude setup-token » dans CLAUDE_CODE_OAUTH_TOKEN (fichier .env), puis redémarrez JobBrew (make restart).'
            : 'Le pilote « API Anthropic » n\'a pas de clé : placez-la dans ANTHROPIC_API_KEY (fichier .env), puis redémarrez JobBrew (make restart).';
    }
}
