<?php

namespace App\Filament\Resources\Offers\Schemas;

use App\Enums\ApplicationStatus;
use App\Filament\Resources\Applications\ApplicationActions;
use App\Models\Application;
use App\Models\LetterVersion;
use App\Models\Offer;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Section;

/**
 * Tab "Dossier de réponse" of the offer page (specification, "Fiche offre";
 * decision 0071): the application and its actions, then the dossier in the
 * order of the specification: reading of the offer, arguments and proofs,
 * weaknesses, letter versions side by side, recommendation. The blocks of the
 * dossier are Blade views fed by ViewOffer::dossierView(); their buttons call
 * the letter actions of the page.
 */
final class DossierTab
{
    /**
     * @return list<Component>
     */
    public static function components(): array
    {
        return [
            Section::make('Candidature')
                ->description('JobBrew n\'envoie rien : vous envoyez vous-même, puis vous notez l\'envoi ici.')
                ->visible(fn (Offer $record): bool => $record->application !== null)
                ->afterHeader([
                    ApplicationActions::validate(),
                    ApplicationActions::markSent(),
                    ApplicationActions::changeStatus(),
                    ApplicationActions::notes(),
                ])
                ->columns(4)
                ->schema([
                    TextEntry::make('application.status')->label('Statut')->badge(),
                    TextEntry::make('chosen_letter')
                        ->label('Lettre choisie')
                        ->state(fn (Offer $record): ?string => self::chosenLetter($record))
                        ->placeholder('Aucune'),
                    TextEntry::make('application.cvVersion.name')->label('CV retenu')->placeholder('—'),
                    TextEntry::make('application.validated_at')->label('Validée le')->dateTime('d/m/Y à H:i')->placeholder('—'),
                    TextEntry::make('application.sent_at')->label('Envoyée le')->dateTime('d/m/Y à H:i')->placeholder('—'),
                    TextEntry::make('application.follow_up_at')
                        ->label('Relance le')
                        ->date('d/m/Y')
                        ->color(fn (Offer $record): ?string => $record->application?->isFollowUpDue() ? 'danger' : null)
                        ->helperText(fn (Offer $record): ?string => $record->application?->isFollowUpDue() ? 'Relance due' : null)
                        ->placeholder('—'),
                    TextEntry::make('application.notes')->label('Notes')->placeholder('—')->columnSpan(2),
                    ViewEntry::make('application_history')
                        ->hiddenLabel()
                        ->view('filament.dossier.history')
                        ->state(fn (Offer $record): array => $record->application?->events->all() ?? [])
                        ->columnSpanFull(),
                ]),
            Section::make('Dossier de réponse')
                ->description(fn ($livewire): ?string => $livewire->dossierView['summary'] ?? null)
                ->schema([self::view('header')]),
            self::section('Lecture de l\'offre', 'reading', 'Ce que le recruteur cherche, et qui va lire la candidature.'),
            self::section('Arguments', 'arguments', 'Chacun relié à une exigence de l\'offre (R…) et prouvé par des lignes du profil maître.'),
            self::section('Points faibles', 'weaknesses', 'Les écarts de l\'analyse, avec la parade possible ou le conseil de ne pas les aborder.'),
            self::section('Versions de lettre', 'letters', 'Côte à côte, avec leurs avantages, leurs inconvénients et le lecteur visé. Choisissez-en une : son texte est copié dans la candidature.'),
            self::section('Recommandation', 'recommendation', null),
        ];
    }

    /**
     * "Version 2 · Conduite technique d'une équipe", for the chosen letter of the application.
     */
    public static function chosenLetter(Offer $record): ?string
    {
        $application = $record->application;

        if (! $application instanceof Application || $application->letter_version_id === null) {
            return null;
        }

        foreach ($record->responseDossiers as $dossier) {
            $index = $dossier->letterVersions->search(fn (LetterVersion $letter): bool => $letter->id === $application->letter_version_id);

            if ($index !== false) {
                $letter = $dossier->letterVersions[$index];

                return 'Version '.($index + 1).' · '.$letter->angle.($letter->isEdited() ? ' (modifiée)' : '').($dossier->id !== $record->responseDossiers->max('id') ? ' — dossier du '.$dossier->created_at->format('d/m/Y') : '');
            }
        }

        return null;
    }

    /**
     * Whether the status of the application lets Emmanuel still change his letter.
     */
    public static function isOpen(?Application $application): bool
    {
        return $application === null || in_array($application->status, [ApplicationStatus::ToValidate, ApplicationStatus::Validated], true);
    }

    private static function section(string $heading, string $view, ?string $description): Section
    {
        return Section::make($heading)
            ->description($description)
            ->id('dossier-section-'.$view)
            ->collapsible()
            ->visible(fn ($livewire): bool => ($livewire->dossierView['dossier'] ?? null) !== null)
            ->schema([self::view($view)]);
    }

    private static function view(string $name): ViewEntry
    {
        return ViewEntry::make('dossier_'.$name)
            ->hiddenLabel()
            ->view('filament.dossier.'.$name)
            ->viewData(fn ($livewire): array => $livewire->dossierView ?? []);
    }
}
