<?php

namespace App\Filament\Resources\Offers\Actions;

use App\Models\Offer;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Écarter" archives an offer, "Restaurer" brings it back: an offer is never deleted.
 */
final class ArchiveOfferAction
{
    public static function archive(): Action
    {
        return Action::make('archive')
            ->label('Écarter')
            ->icon(Heroicon::OutlinedArchiveBox)
            ->color('gray')
            ->visible(fn (Offer $record): bool => $record->archived_at === null)
            ->requiresConfirmation()
            ->modalHeading('Écarter cette offre ?')
            ->modalDescription('Elle quitte la liste mais reste consultable avec le filtre « Écartées ». Rien n\'est supprimé.')
            ->modalSubmitActionLabel('Écarter')
            ->action(function (Offer $record): void {
                $record->update(['archived_at' => now()]);

                Notification::make()->title('Offre écartée')->success()->send();
            });
    }

    public static function restore(): Action
    {
        return Action::make('restore')
            ->label('Restaurer')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('gray')
            ->visible(fn (Offer $record): bool => $record->archived_at !== null)
            ->action(function (Offer $record): void {
                $record->update(['archived_at' => null]);

                Notification::make()->title('Offre restaurée')->success()->send();
            });
    }
}
