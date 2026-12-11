<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Dossier\DossierWork;
use App\Dossier\ForbiddenTerms;
use App\Dossier\LetterText;
use App\Enums\DossierStatus;
use App\Filament\Resources\Offers\Actions\ArchiveOfferAction;
use App\Filament\Resources\Offers\Actions\PasteFullTextAction;
use App\Filament\Resources\Offers\Actions\RerunAnalysisAction;
use App\Filament\Resources\Offers\DossierView;
use App\Filament\Resources\Offers\OfferFormat;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\CvVersion;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Tracking\ApplicationRefused;
use App\Tracking\ApplicationTracker;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Computed;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Offer page: tab "Offre et analyse" (verdict and table of gaps, full text and
 * its versions, sightings, original e-mail or API response) and tab "Dossier
 * de réponse" (decision 0071), whose buttons call the letter actions below
 * with the letter as argument.
 */
class ViewOffer extends ViewRecord
{
    protected static string $resource = OfferResource::class;

    protected static ?string $breadcrumb = 'Fiche';

    /** Dossier shown in the tab; empty: the latest one. */
    public ?int $dossierId = null;

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    protected function resolveRecord(int|string $key): Offer
    {
        return Offer::query()->with(OfferFormat::PAGE_RELATIONS)->findOrFail($key);
    }

    /**
     * Everything the "Dossier de réponse" tab shows, computed once per request.
     *
     * @return array<string, mixed>
     */
    #[Computed]
    public function dossierView(): array
    {
        return DossierView::data($this->getRecord(), $this->dossierId);
    }

    /**
     * Called every 5 seconds by the tab while Claude works on the dossier.
     */
    public function refreshDossier(): void
    {
        $this->reloadOffer();
    }

    public function updatedDossierId(): void
    {
        unset($this->dossierView);
    }

    protected function getHeaderActions(): array
    {
        return [
            PasteFullTextAction::make(),
            RerunAnalysisAction::make(),
            $this->prepareDossierAction(),
            ArchiveOfferAction::archive(),
            ArchiveOfferAction::restore(),
        ];
    }

    public function prepareDossierAction(): Action
    {
        return Action::make('prepareDossier')
            ->label(fn (Offer $record): string => $record->responseDossiers->isEmpty() ? 'Préparer le dossier' : 'Préparer un nouveau dossier')
            ->icon(Heroicon::OutlinedDocumentText)
            ->color(fn (Offer $record): string => $record->responseDossiers->isEmpty() ? 'primary' : 'gray')
            ->visible(fn (Offer $record): bool => $record->canHaveDossier() && ! DossierWork::isRunning($record))
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedDocumentText)
            ->modalHeading(fn (Offer $record): string => $record->responseDossiers->isEmpty() ? 'Préparer le dossier de réponse' : 'Préparer un nouveau dossier')
            ->modalDescription(fn (Offer $record): string => 'Claude lit l\'offre et son analyse, puis propose les arguments et leurs preuves, les points faibles, deux ou trois versions de lettre et le CV à envoyer, à partir du profil maître. Compter une à deux minutes ; l\'appel compte dans le plafond du jour ou le budget du mois.'
                .($record->responseDossiers->isEmpty() ? '' : ' Le dossier actuel est gardé.'))
            ->modalSubmitActionLabel('Préparer')
            ->action(function (Offer $record): void {
                $refusal = app(DossierWork::class)->prepare($record);
                $this->reloadOffer();

                match (true) {
                    $refusal !== null => Notification::make()->title('Dossier non demandé')->body($refusal)->danger()->send(),
                    $record->dossier_status === DossierStatus::Failed => Notification::make()->title('Le dossier n\'a pas pu être préparé')->body($record->dossier_error)->danger()->send(),
                    $record->dossier_status === DossierStatus::Pending => Notification::make()->title('Claude prépare le dossier')->body('L\'onglet « Dossier de réponse » se met à jour tout seul.')->success()->send(),
                    default => Notification::make()->title('Dossier de réponse prêt')->success()->send(),
                };

                $this->redirect(OfferResource::getUrl('view', ['record' => $record, 'onglet' => 'dossier']));
            });
    }

    public function chooseLetterAction(): Action
    {
        return Action::make('chooseLetter')
            ->label('Choisir')
            ->action(function (array $arguments): void {
                $letter = $this->letter($arguments);

                try {
                    app(ApplicationTracker::class)->chooseLetter($letter);
                } catch (ApplicationRefused $exception) {
                    Notification::make()->title('Version non choisie')->body($exception->getMessage())->danger()->send();

                    return;
                }

                $this->reloadOffer();
                Notification::make()->title('Version choisie')->body('Son texte est copié dans la candidature.')->success()->send();
            });
    }

    public function editLetterAction(): Action
    {
        return Action::make('editLetter')
            ->label('Modifier')
            ->modalHeading('Modifier la lettre')
            ->modalDescription('Le texte de Claude reste gardé : votre version le remplace pour la copie et la candidature. Videz le champ pour revenir au texte de Claude.')
            ->modalWidth('3xl')
            ->fillForm(fn (array $arguments): array => ['text' => $this->letter($arguments)->finalText()])
            ->schema([
                Textarea::make('text')->label('Lettre')->rows(18)->autosize(),
            ])
            ->modalSubmitActionLabel('Enregistrer')
            ->action(function (array $data, array $arguments): void {
                $letter = $this->letter($arguments);
                app(ApplicationTracker::class)->editLetter($letter, $data['text'] ?? '');
                $letter->refresh();
                $this->reloadOffer();

                $terms = ForbiddenTerms::current()->find($letter->finalText());

                if ($terms !== []) {
                    Notification::make()->title('Lettre enregistrée, avec un terme interdit')->body(ApplicationTracker::forbiddenMessage($terms))->warning()->send();

                    return;
                }

                Notification::make()
                    ->title($letter->isEdited() ? 'Lettre modifiée' : 'Texte de Claude rétabli')
                    ->body(LetterText::words($letter->finalText()).' mots, signature comprise.')
                    ->success()
                    ->send();
            });
    }

    public function regenerateLetterAction(): Action
    {
        return Action::make('regenerateLetter')
            ->label('Régénérer')
            ->modalHeading('Nouvelle version avec une consigne')
            ->modalDescription('Claude réécrit cette lettre, telle que vous la voyez, selon votre consigne. La nouvelle version s\'ajoute au dossier ; celle-ci est gardée. L\'appel compte dans le plafond du jour ou le budget du mois.')
            ->schema([
                TextInput::make('instruction')
                    ->label('Consigne')
                    ->placeholder('Plus court ; insiste sur la relation client…')
                    ->datalist(['Plus court', 'Plus direct', 'Insiste sur la relation client', 'Insiste sur l\'expertise technique', 'Pour un dirigeant de PME'])
                    ->required()
                    ->maxLength(500),
            ])
            ->modalSubmitActionLabel('Régénérer')
            ->action(function (array $data, array $arguments): void {
                $refusal = app(DossierWork::class)->regenerate($this->letter($arguments), $data['instruction']);
                $this->reloadOffer();
                $record = $this->getRecord();

                match (true) {
                    $refusal !== null => Notification::make()->title('Version non demandée')->body($refusal)->danger()->send(),
                    $record->dossier_status === DossierStatus::Failed => Notification::make()->title('La nouvelle version n\'a pas pu être écrite')->body($record->dossier_error)->danger()->send(),
                    $record->dossier_status === DossierStatus::Pending => Notification::make()->title('Claude écrit la nouvelle version')->body('Elle apparaîtra à la suite des autres.')->success()->send(),
                    default => Notification::make()->title('Nouvelle version ajoutée')->success()->send(),
                };
            });
    }

    public function downloadCvAction(): Action
    {
        return Action::make('downloadCv')
            ->label('Télécharger le CV recommandé')
            ->action(function (array $arguments): ?StreamedResponse {
                $cv = CvVersion::query()->find($arguments['cv'] ?? null);

                if ($cv === null || ! $cv->fileExists()) {
                    Notification::make()->title('PDF introuvable')->body('Déposez le fichier de cette version dans « Profil maître » > « Versions du CV ».')->danger()->send();

                    return null;
                }

                return Storage::disk('local')->download($cv->file_path);
            });
    }

    /**
     * A letter of this offer, from the arguments of an action.
     *
     * @param  array<string, mixed>  $arguments
     */
    private function letter(array $arguments): LetterVersion
    {
        return LetterVersion::query()
            ->whereKey($arguments['letter'] ?? null)
            ->whereHas('responseDossier', fn ($query) => $query->where('offer_id', $this->getRecord()->getKey()))
            ->firstOrFail();
    }

    private function reloadOffer(): void
    {
        OfferFormat::reload($this->getRecord());
        unset($this->dossierView);
    }
}
