<?php

namespace App\Notifications;

use App\Ai\AiLimitReached;
use App\Ai\AiUnavailable;
use App\Enums\AnalysisStatus;
use App\Enums\NotificationKind;
use App\Models\Offer;
use Carbon\CarbonInterface;

/**
 * "Once the limit is reached, the calls stop and Emmanuel is told"
 * (specification): one notification per day for the daily cap or a pause
 * asked by Claude, one per month for the budget. Nothing for a driver without
 * token: a setup state, shown in "Paramètres" and on the offer list.
 */
final readonly class AiLimitNotice
{
    public function __construct(private Notifier $notifier) {}

    public function handle(AiLimitReached $event): void
    {
        $period = match ($event->reason) {
            AiUnavailable::MONTHLY_BUDGET => now()->format('Y-m'),
            AiUnavailable::DAILY_CAP, AiUnavailable::RATE_LIMITED => now()->format('Y-m-d'),
            default => null,
        };

        if ($period === null) {
            return;
        }

        $waiting = Offer::query()->where('analysis_status', AnalysisStatus::Pending)->whereNull('archived_at')->count();

        $this->notifier->notify(NotificationKind::AiLimit, "ai_limit:{$event->reason}:{$period}", self::message($event->reason, $event->message, $waiting));
    }

    public static function message(string $reason, string $text, int $waiting, ?CarbonInterface $at = null): Message
    {
        $at ??= now();

        return new Message(
            title: match ($reason) {
                AiUnavailable::DAILY_CAP => 'Analyses arrêtées : plafond du '.$at->format('d/m').' atteint',
                AiUnavailable::MONTHLY_BUDGET => 'Analyses arrêtées : budget de '.$at->translatedFormat('F').' atteint',
                default => 'Analyses en pause : Claude demande d\'attendre',
            },
            lines: [
                $text,
                $waiting === 0
                    ? 'Aucune offre n\'attend son analyse pour l\'instant.'
                    : ($waiting === 1 ? '1 offre attend son analyse' : "{$waiting} offres attendent leur analyse").' ; elles seront analysées dès que la limite sera levée, sans rien faire.',
            ],
            appUrl: url('/parametres'),
        );
    }
}
