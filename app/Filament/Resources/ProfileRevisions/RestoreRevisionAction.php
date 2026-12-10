<?php

namespace App\Filament\Resources\ProfileRevisions;

use App\Models\ProfileRevision;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use LogicException;

/**
 * Puts an item of the master profile back to the version kept in the history.
 */
final class RestoreRevisionAction
{
    public static function make(): Action
    {
        return Action::make('restore')
            ->label('Restaurer')
            ->icon(Heroicon::OutlinedArrowUturnLeft)
            ->color('warning')
            ->requiresConfirmation()
            ->modalHeading('Restaurer la version précédente ?')
            ->modalDescription('L\'élément reprend les valeurs d\'avant ce changement. La version actuelle reste dans l\'historique.')
            ->modalSubmitActionLabel('Restaurer')
            ->action(function (ProfileRevision $record): void {
                try {
                    $record->restore();
                } catch (LogicException $exception) {
                    Notification::make()->title($exception->getMessage())->danger()->send();

                    return;
                }

                Notification::make()->title('Version précédente restaurée')->success()->send();
            });
    }
}
