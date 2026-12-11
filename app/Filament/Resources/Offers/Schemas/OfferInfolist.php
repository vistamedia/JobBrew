<?php

namespace App\Filament\Resources\Offers\Schemas;

use App\Enums\AnalysisStatus;
use App\Enums\OfferCompleteness;
use App\Enums\Verdict;
use App\Filament\Resources\AlertEmails\AlertEmailResource;
use App\Filament\Resources\Offers\OfferFormat;
use App\Models\Offer;
use App\Models\Setting;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/**
 * Offer page, in two tabs (decision 0071). "Offre et analyse": verdict, table
 * of gaps of the analysis (decision 0060), offer details, full text and its
 * versions, sightings, original e-mail or France Travail response. Texts are
 * shown as received, line breaks included; e-mails are never rendered as HTML
 * (decision 0043). "Dossier de réponse": see DossierTab.
 */
class OfferInfolist
{
    public static function configure(Schema $schema): Schema
    {
        [$days, $reposts] = Setting::recycledThresholds();

        return $schema
            ->columns(1)
            ->components([
                Tabs::make('fiche')
                    ->hiddenLabel()
                    ->persistTabInQueryString('onglet')
                    ->contained(false)
                    ->tabs([
                        Tab::make('Offre et analyse')
                            ->key('offre')
                            ->icon(Heroicon::OutlinedBriefcase)
                            ->schema([
                                Section::make()
                                    ->columns(4)
                                    ->schema([
                                        TextEntry::make('verdict')
                                            ->label('Verdict')
                                            ->state(fn (Offer $record): Verdict|AnalysisStatus|null => OfferFormat::verdictBadge($record))
                                            ->badge()
                                            ->placeholder('À analyser'),
                                        TextEntry::make('score')
                                            ->label('Score')
                                            ->placeholder('—'),
                                        TextEntry::make('completeness')
                                            ->label('Texte')
                                            ->badge()
                                            ->color(fn (Offer $record): string => $record->completeness === OfferCompleteness::Full ? 'success' : 'warning'),
                                        TextEntry::make('signal')
                                            ->label('Signal')
                                            ->state(fn (Offer $record): ?string => $record->isRecycled($days, $reposts) ? 'Ancienne ou recyclée' : null)
                                            ->badge()
                                            ->color('warning')
                                            ->placeholder('—'),
                                        TextEntry::make('verdict_reason')
                                            ->label('Raison du verdict')
                                            ->placeholder(fn (Offer $record): string => match (true) {
                                                $record->analysis_status === AnalysisStatus::Failed => 'L\'analyse a échoué : voir ci-dessous.',
                                                default => 'En attente de l\'analyse par Claude.',
                                            })
                                            ->columnSpanFull(),
                                        TextEntry::make('analysis_error')
                                            ->label(fn (Offer $record): string => $record->analysis_status === AnalysisStatus::Failed ? 'Analyse en échec' : 'Analyse en attente')
                                            ->color(fn (Offer $record): string => $record->analysis_status === AnalysisStatus::Failed ? 'danger' : 'warning')
                                            ->visible(fn (Offer $record): bool => filled($record->analysis_error) && $record->analysis_status !== AnalysisStatus::Done)
                                            ->columnSpanFull(),
                                        TextEntry::make('archived_at')
                                            ->label('Écartée le')
                                            ->dateTime('d/m/Y à H:i')
                                            ->visible(fn (Offer $record): bool => $record->archived_at !== null),
                                    ]),
                                Section::make('Tableau des écarts')
                                    ->description(fn (Offer $record): string => OfferFormat::analysisSummary($record)
                                        ?? 'Exigences de l\'offre, niveau demandé, niveau du profil maître, preuve et écart.')
                                    ->visible(fn (Offer $record): bool => ($record->analysis['requirements'] ?? []) !== [])
                                    ->collapsible()
                                    ->schema([
                                        ViewEntry::make('analysis')
                                            ->hiddenLabel()
                                            ->view('filament.offer-analysis'),
                                    ]),
                                Section::make('Offre')
                                    ->columns(4)
                                    ->schema([
                                        TextEntry::make('company')->label('Entreprise')->placeholder('—'),
                                        TextEntry::make('location')->label('Lieu')->placeholder('—'),
                                        TextEntry::make('contract_type')->label('Contrat')->placeholder('—'),
                                        TextEntry::make('remote')->label('Télétravail')->placeholder('—'),
                                        TextEntry::make('salary')
                                            ->label('Salaire')
                                            ->state(fn (Offer $record): ?string => OfferFormat::salary($record))
                                            ->helperText(fn (Offer $record): ?string => $record->salary_min !== null || $record->salary_max !== null ? $record->salary_text : null)
                                            ->placeholder('—'),
                                        TextEntry::make('published_at')->label('Publiée le')->dateTime('d/m/Y à H:i')->placeholder('—'),
                                        TextEntry::make('source.name')->label('Reçue par'),
                                        TextEntry::make('url')
                                            ->label('Lien d\'origine')
                                            ->state(fn (Offer $record): ?string => $record->url === null ? null : 'Ouvrir l\'offre d\'origine')
                                            ->url(fn (Offer $record): ?string => $record->url)
                                            ->openUrlInNewTab()
                                            ->color('primary')
                                            ->placeholder('—'),
                                    ]),
                                Section::make('Texte intégral')
                                    ->description(fn (Offer $record): string => $record->completeness === OfferCompleteness::Full
                                        ? 'Le plus complet des textes reçus, tel quel.'
                                        : 'Extrait de l\'alerte seulement : « Coller l\'offre complète » ajoute le texte de la page.')
                                    ->schema([
                                        ViewEntry::make('full_text')
                                            ->hiddenLabel()
                                            ->state(fn (Offer $record): ?string => $record->description ?? $record->excerpt)
                                            ->view('filament.as-received', ['placeholder' => 'Aucun texte.']),
                                    ]),
                                Section::make(fn (Offer $record): string => 'Versions du texte ('.$record->texts->count().')')
                                    ->description('Chaque texte reçu ou collé est gardé ; un nouveau texte ne remplace jamais l\'ancien.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->visible(fn (Offer $record): bool => $record->texts->isNotEmpty())
                                    ->schema([
                                        RepeatableEntry::make('texts')
                                            ->hiddenLabel()
                                            ->columns(4)
                                            ->schema([
                                                TextEntry::make('source')->label('Source')->badge(),
                                                TextEntry::make('captured_at')->label('Reçu le')->dateTime('d/m/Y à H:i'),
                                                TextEntry::make('length')
                                                    ->label('Longueur')
                                                    ->state(fn ($record): string => number_format(mb_strlen($record->content), 0, ',', ' ').' caractères'),
                                                ViewEntry::make('content')
                                                    ->label('Texte')
                                                    ->view('filament.as-received')
                                                    ->columnSpanFull(),
                                            ]),
                                    ]),
                                Section::make('Apparitions')
                                    ->description('Où et quand l\'offre a été vue : doublons sur d\'autres sources, republications.')
                                    ->columns(4)
                                    ->schema([
                                        TextEntry::make('first_seen_at')->label('Première vue')->dateTime('d/m/Y à H:i')->placeholder('—'),
                                        TextEntry::make('last_seen_at')->label('Dernière vue')->dateTime('d/m/Y à H:i')->placeholder('—'),
                                        TextEntry::make('online')
                                            ->label('En ligne depuis')
                                            ->state(fn (Offer $record): ?string => OfferFormat::onlineDays($record))
                                            ->placeholder('—'),
                                        TextEntry::make('repost_count')->label('Republications'),
                                        RepeatableEntry::make('sightings')
                                            ->label('Autres apparitions')
                                            ->columns(5)
                                            ->columnSpanFull()
                                            ->placeholder('Aucune autre apparition.')
                                            ->schema([
                                                TextEntry::make('kind')->label('Type')->badge(),
                                                TextEntry::make('source.name')->label('Source'),
                                                TextEntry::make('seen_at')->label('Vue le')->dateTime('d/m/Y à H:i'),
                                                TextEntry::make('published_at')->label('Publiée le')->dateTime('d/m/Y')->placeholder('—'),
                                                TextEntry::make('url')
                                                    ->label('Lien')
                                                    ->state(fn ($record): ?string => $record->url === null ? null : ($record->external_id ?? 'Lien'))
                                                    ->url(fn ($record): ?string => $record->url)
                                                    ->openUrlInNewTab()
                                                    ->color('primary')
                                                    ->placeholder('—'),
                                            ]),
                                    ]),
                                Section::make('E-mail d\'origine')
                                    ->columns(3)
                                    ->visible(fn (Offer $record): bool => $record->alertEmail !== null)
                                    ->schema([
                                        TextEntry::make('alertEmail.subject')
                                            ->label('Objet')
                                            ->url(fn (Offer $record): ?string => $record->alertEmail === null ? null : AlertEmailResource::getUrl('view', ['record' => $record->alertEmail]))
                                            ->color('primary'),
                                        TextEntry::make('alertEmail.sender')->label('Expéditeur'),
                                        TextEntry::make('alertEmail.received_at')->label('Reçu le')->dateTime('d/m/Y à H:i'),
                                    ]),
                                Section::make('Réponse d\'origine de France Travail')
                                    ->description('Le JSON reçu de l\'API, octet pour octet.')
                                    ->collapsible()
                                    ->collapsed()
                                    ->visible(fn (Offer $record): bool => $record->raw_payload !== null)
                                    ->schema([
                                        ViewEntry::make('raw_payload')
                                            ->hiddenLabel()
                                            ->view('filament.as-received', ['mono' => true]),
                                    ]),
                            ]),
                        Tab::make('Dossier de réponse')
                            ->key('dossier')
                            ->icon(Heroicon::OutlinedDocumentText)
                            ->badge(fn (Offer $record): ?string => $record->responseDossiers->isEmpty() ? null : (string) $record->responseDossiers->count())
                            ->schema(DossierTab::components()),
                    ]),
            ]);
    }
}
