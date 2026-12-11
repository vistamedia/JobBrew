<?php

namespace App\Filament\Resources\Runs;

use App\Enums\RunStatus;
use App\Filament\Actions\RunNowAction;
use App\Filament\Resources\Runs\Pages\ListRuns;
use App\Filament\Resources\Runs\Pages\ViewRun;
use App\Filament\Resources\Runs\RelationManagers\SearchResultsRelationManager;
use App\Models\Run;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Run log (decisions 0046 to 0048): each run of the robot, its counters per
 * source and its errors, kept in full. "Lancer un passage" starts one at once,
 * "Relancer" retries a failed or partial run.
 */
class RunResource extends Resource
{
    protected static ?string $model = Run::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArrowPathRoundedSquare;

    protected static string|UnitEnum|null $navigationGroup = 'Veille';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Passages';

    protected static ?string $modelLabel = 'passage';

    protected static ?string $pluralModelLabel = 'passages';

    protected static ?string $breadcrumb = 'Passages';

    protected static ?string $slug = 'passages';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('started_at', 'desc')
            ->poll('10s')
            ->recordUrl(fn (Run $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('id')
                    ->label('N°')
                    ->sortable(),
                TextColumn::make('started_at')
                    ->label('Début')
                    ->dateTime('d/m/Y à H:i')
                    ->sortable(),
                TextColumn::make('trigger')
                    ->label('Déclencheur')
                    ->badge()
                    ->color('gray'),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge(),
                TextColumn::make('duration')
                    ->label('Durée')
                    ->state(fn (Run $record): ?string => RunFormat::duration($record))
                    ->placeholder('en cours'),
                TextColumn::make('france_travail')
                    ->label('France Travail')
                    ->state(fn (Run $record): ?string => RunFormat::summary($record, 'france_travail'))
                    ->placeholder('—'),
                TextColumn::make('alerts')
                    ->label('Alertes e-mail')
                    ->state(fn (Run $record): ?string => RunFormat::summary($record, 'gmail_'))
                    ->description(fn (Run $record): ?string => ($emails = (int) ($record->counts['emails']['received'] ?? 0)) > 0 ? $emails.' e-mail'.($emails > 1 ? 's' : '') : null)
                    ->placeholder('—'),
                TextColumn::make('errors_count')
                    ->label('Erreurs')
                    ->state(fn (Run $record): int => count($record->errors ?? []))
                    ->badge()
                    ->color(fn (int $state): string => $state > 0 ? 'danger' : 'gray'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(RunStatus::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
                RunNowAction::retry(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('status')->label('Statut')->badge(),
                        TextEntry::make('trigger')->label('Déclencheur')->badge()->color('gray'),
                        TextEntry::make('started_at')->label('Début')->dateTime('d/m/Y à H:i:s'),
                        TextEntry::make('duration')
                            ->label('Durée')
                            ->state(fn (Run $record): ?string => RunFormat::duration($record))
                            ->placeholder('En cours'),
                        TextEntry::make('since')
                            ->label('Offres publiées depuis')
                            ->dateTime('d/m/Y à H:i')
                            ->placeholder('Les dernières 24 heures (aucun passage réussi avant)'),
                        TextEntry::make('retry_of_id')
                            ->label('Relance du passage')
                            ->formatStateUsing(fn (int $state): string => "n° {$state}")
                            ->url(fn (Run $record): ?string => $record->retry_of_id === null ? null : static::getUrl('view', ['record' => $record->retry_of_id]))
                            ->color('primary')
                            ->placeholder('—'),
                        TextEntry::make('n8n_execution_id')
                            ->label('Exécution n8n')
                            ->formatStateUsing(fn (string $state): string => "n° {$state}")
                            ->url(fn (Run $record): ?string => RunFormat::n8nUrl($record), shouldOpenInNewTab: true)
                            ->color('primary')
                            ->placeholder('—'),
                    ]),
                Section::make('Offres par source')
                    ->description('Calculé par Laravel à partir de ce qu\'il a reçu : rejouer une requête ne compte rien deux fois. « Hors recherche » : fiche France Travail lue pour son intitulé, sans aucun mot-clé dans son texte complet.')
                    ->schema([
                        ViewEntry::make('sources')
                            ->hiddenLabel()
                            ->state(fn (Run $record): array => RunFormat::sources($record))
                            ->view('filament.run-sources'),
                    ]),
                Section::make('Verdicts des nouvelles offres')
                    ->description('Offres créées par ce passage, avec leur verdict : filtres, puis analyse par Claude ; recalculé après chaque analyse.')
                    ->visible(fn (Run $record): bool => isset($record->counts['verdicts']))
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('verdicts')
                            ->hiddenLabel()
                            ->state(fn (Run $record): array => RunFormat::counters($record, 'verdicts', RunFormat::VERDICT_COLUMNS))
                            ->view('filament.run-counters'),
                    ]),
                Section::make('Robot France Travail')
                    ->description('Pages du site lues par n8n, à 3 secondes d\'intervalle, sans recherche par mots-clés.')
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('robot')
                            ->hiddenLabel()
                            ->state(fn (Run $record): array => RunFormat::counters($record, 'robot', RunFormat::ROBOT_COLUMNS))
                            ->view('filament.run-counters'),
                    ]),
                Section::make('E-mails d\'alerte')
                    ->description('E-mails du libellé Gmail « Offres » sans « Offres/traité », reçus pendant ce passage.')
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('emails')
                            ->hiddenLabel()
                            ->state(fn (Run $record): array => RunFormat::counters($record, 'emails', RunFormat::EMAIL_COLUMNS))
                            ->view('filament.run-counters'),
                    ]),
                Section::make(fn (Run $record): string => 'Erreurs ('.count($record->errors ?? []).')')
                    ->visible(fn (Run $record): bool => ($record->errors ?? []) !== [])
                    ->schema([
                        RepeatableEntry::make('errors')
                            ->hiddenLabel()
                            ->columns(4)
                            ->schema([
                                TextEntry::make('at')->label('À')->dateTime('H:i:s'),
                                TextEntry::make('context')->label('Où'),
                                TextEntry::make('message')->label('Erreur')->columnSpan(2),
                            ]),
                    ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [
            SearchResultsRelationManager::class,
        ];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListRuns::route('/'),
            'view' => ViewRun::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
