<?php

namespace App\Filament\Resources\Offers\Actions;

use App\Enums\OfferTextSource;
use App\Ingestion\OfferIngestor;
use App\Models\Offer;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Coller l'offre complète": Emmanuel opens the original page in his browser,
 * copies the text and pastes it here. The text is kept as pasted and added to
 * the versions already known; nothing is replaced.
 */
final class PasteFullTextAction
{
    public static function make(): Action
    {
        return Action::make('pasteFullText')
            ->label('Coller l\'offre complète')
            ->icon(Heroicon::OutlinedClipboardDocument)
            ->color('primary')
            ->visible(fn (Offer $record): bool => $record->archived_at === null)
            ->modalHeading('Coller l\'offre complète')
            ->modalDescription('Ouvrez le lien d\'origine dans votre navigateur, copiez tout le texte de l\'offre et collez-le ici, tel quel. Il s\'ajoute aux versions déjà connues : rien n\'est remplacé.')
            ->modalSubmitActionLabel('Ajouter le texte')
            ->schema([
                Textarea::make('content')
                    ->label('Texte de l\'offre')
                    ->required()
                    ->rows(16),
            ])
            ->action(function (Offer $record, array $data): void {
                $added = app(OfferIngestor::class)->attachText($record, OfferTextSource::Paste, (string) $data['content']);
                // The offer page shows the texts loaded with the record: reload them.
                $record->refresh();

                if (! $added) {
                    Notification::make()->title('Ce texte est déjà enregistré')->warning()->send();

                    return;
                }

                Notification::make()
                    ->title('Texte ajouté')
                    ->body('L\'offre est complète ; les filtres ont été appliqués de nouveau.')
                    ->success()
                    ->send();
            });
    }
}
