<?php

namespace App\Filament\Resources\Offers\Actions;

use App\Ai\AiAvailability;
use App\Enums\AnalysisStatus;
use App\Enums\OfferCompleteness;
use App\Filament\Resources\Offers\OfferFormat;
use App\Jobs\AnalyzeOffer;
use App\Models\Offer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Relancer l'analyse" (specification, "Offres"): a new call to Claude, even
 * if the same request was already answered. The current verdict stays until
 * the new analysis replaces it; if the new one fails, it is kept and the
 * failure is shown beside it. A filtered offer or an excerpt is never analysed.
 */
final class RerunAnalysisAction
{
    public static function make(): Action
    {
        return Action::make('rerunAnalysis')
            ->label(fn (Offer $record): string => $record->analysis_status === AnalysisStatus::Pending && $record->verdict === null ? 'Lancer l\'analyse' : 'Relancer l\'analyse')
            ->icon(Heroicon::OutlinedSparkles)
            ->color('gray')
            ->visible(fn (Offer $record): bool => $record->archived_at === null
                && $record->completeness === OfferCompleteness::Full
                && $record->filtered_by === null)
            ->requiresConfirmation()
            ->modalHeading('Relancer l\'analyse')
            ->modalDescription('Claude analyse de nouveau l\'offre avec le profil maître actuel. L\'appel compte dans le plafond du jour (abonnement) ou dans le budget du mois (API). Le verdict actuel reste affiché jusqu\'au nouveau.')
            ->modalSubmitActionLabel('Relancer')
            ->action(function (Offer $record): void {
                $record->update(['analysis_status' => AnalysisStatus::Pending, 'analysis_error' => null]);
                $blocker = app(AiAvailability::class)->blocker();

                AnalyzeOffer::dispatch($record->id, force: true);
                OfferFormat::reload($record);

                match (true) {
                    $blocker !== null => Notification::make()->title('Analyse en attente')->body($blocker)->warning()->send(),
                    $record->analysis_status === AnalysisStatus::Done => Notification::make()->title('Offre analysée')->success()->send(),
                    $record->analysis_status === AnalysisStatus::Failed => Notification::make()->title('Analyse en échec')->body($record->analysis_error)->danger()->send(),
                    default => Notification::make()->title('Analyse demandée')->body('Claude analyse l\'offre ; la fiche se met à jour dans quelques minutes.')->success()->send(),
                };
            });
    }
}
