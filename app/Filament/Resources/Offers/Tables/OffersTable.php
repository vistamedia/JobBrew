<?php

namespace App\Filament\Resources\Offers\Tables;

use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\Verdict;
use App\Filament\Resources\Offers\Actions\ArchiveOfferAction;
use App\Filament\Resources\Offers\Actions\PasteFullTextAction;
use App\Filament\Resources\Offers\Actions\RerunAnalysisAction;
use App\Filament\Resources\Offers\OfferFormat;
use App\Models\Offer;
use App\Models\Setting;
use App\Models\Source;
use Filament\Actions\ActionGroup;
use Filament\Actions\ViewAction;
use Filament\Forms\Components\DatePicker;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * List of the offers, by date then score (specification, "Offres" screen).
 */
class OffersTable
{
    /** Date of an offer for sorting and the period filter: its publication, or the first time it was seen. */
    private const string OFFER_DATE = 'COALESCE(published_at, first_seen_at)';

    public static function configure(Table $table): Table
    {
        [$days, $reposts] = Setting::recycledThresholds();

        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['source', 'sightings.source']))
            ->defaultSort(fn (Builder $query) => $query->orderByRaw(self::OFFER_DATE.' DESC')->orderByDesc('score')->orderByDesc('id'))
            ->recordUrl(fn (Offer $record): string => route('filament.admin.resources.offres.view', $record))
            ->striped()
            ->columns([
                TextColumn::make('title')
                    ->label('Offre')
                    ->weight('medium')
                    ->wrap()
                    ->searchable(['title', 'company', 'location'])
                    ->description(fn (Offer $record): string => implode(' · ', array_filter([
                        $record->company,
                        $record->location,
                        $record->archived_at !== null ? 'Écartée' : null,
                    ]))),
                TextColumn::make('contract_type')
                    ->label('Contrat')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('salary')
                    ->label('Salaire')
                    ->state(fn (Offer $record): ?string => OfferFormat::salary($record))
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('verdict')
                    ->label('Verdict')
                    ->state(fn (Offer $record): Verdict|AnalysisStatus|null => OfferFormat::verdictBadge($record))
                    ->badge()
                    ->placeholder('À analyser')
                    ->sortable(),
                TextColumn::make('score')
                    ->label('Score')
                    ->numeric()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('sources')
                    ->label('Sources')
                    ->state(fn (Offer $record): array => $record->sourceNames())
                    ->badge()
                    ->listWithLineBreaks()
                    ->color('gray')
                    ->toggleable(),
                TextColumn::make('online')
                    ->label('En ligne')
                    ->state(fn (Offer $record): ?string => OfferFormat::onlineDays($record))
                    ->badge()
                    ->color(fn (Offer $record): string => $record->isRecycled($days, $reposts) ? 'warning' : 'gray')
                    ->description(fn (Offer $record): ?string => $record->isRecycled($days, $reposts) ? 'Ancienne ou recyclée' : null),
                TextColumn::make('repost_count')
                    ->label('Republ.')
                    ->tooltip('Republications')
                    ->numeric()
                    ->toggleable(),
            ])
            ->filters([
                SelectFilter::make('verdict')
                    ->label('Verdict')
                    ->multiple()
                    ->options([
                        ...collect(Verdict::cases())->mapWithKeys(fn (Verdict $verdict): array => [$verdict->value => $verdict->getLabel()])->all(),
                        'pending' => 'À analyser',
                        'failed' => 'Analyse en échec',
                    ])
                    ->query(function (Builder $query, array $data): void {
                        $values = $data['values'] ?? [];

                        if ($values === []) {
                            return;
                        }

                        $query->where(fn (Builder $query) => $query
                            ->whereIn('verdict', array_diff($values, ['pending', 'failed']))
                            ->when(in_array('pending', $values, true), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                                ->whereNull('verdict')
                                ->where(fn (Builder $query) => $query->whereNull('analysis_status')->orWhere('analysis_status', '!=', AnalysisStatus::Failed))))
                            ->when(in_array('failed', $values, true), fn (Builder $query) => $query->orWhere(fn (Builder $query) => $query
                                ->whereNull('verdict')
                                ->where('analysis_status', AnalysisStatus::Failed))));
                    }),
                SelectFilter::make('application_status')
                    ->label('Statut de candidature')
                    ->multiple()
                    ->options(ApplicationStatus::class)
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['values'] ?? [],
                        fn (Builder $query, array $statuses) => $query->whereHas('application', fn (Builder $query) => $query->whereIn('status', $statuses)),
                    )),
                SelectFilter::make('source')
                    ->label('Source')
                    ->options(fn (): array => Source::query()->orderBy('id')->pluck('name', 'id')->all())
                    ->query(fn (Builder $query, array $data) => $query->when(
                        $data['value'] ?? null,
                        fn (Builder $query, string $source) => $query->where(fn (Builder $query) => $query
                            ->where('source_id', $source)
                            ->orWhereHas('sightings', fn (Builder $query) => $query->where('source_id', $source))),
                    )),
                Filter::make('period')
                    ->label('Période')
                    ->schema([
                        DatePicker::make('from')->label('Publiée depuis le'),
                        DatePicker::make('until')->label('Publiée jusqu\'au'),
                    ])
                    ->query(fn (Builder $query, array $data) => $query
                        ->when($data['from'] ?? null, fn (Builder $query, string $date) => $query->whereRaw('DATE('.self::OFFER_DATE.') >= ?', [$date]))
                        ->when($data['until'] ?? null, fn (Builder $query, string $date) => $query->whereRaw('DATE('.self::OFFER_DATE.') <= ?', [$date])))
                    ->indicateUsing(fn (array $data): array => array_values(array_filter([
                        filled($data['from'] ?? null) ? 'Depuis le '.date('d/m/Y', strtotime($data['from'])) : null,
                        filled($data['until'] ?? null) ? 'Jusqu\'au '.date('d/m/Y', strtotime($data['until'])) : null,
                    ]))),
                Filter::make('recycled')
                    ->label('Anciennes ou recyclées')
                    ->toggle()
                    ->query(fn (Builder $query) => $query->recycled($days, $reposts)),
                TernaryFilter::make('archived')
                    ->label('Écartées')
                    ->placeholder('Toutes')
                    ->trueLabel('Écartées seulement')
                    ->falseLabel('Sans les écartées')
                    ->default(false)
                    ->queries(
                        true: fn (Builder $query) => $query->whereNotNull('archived_at'),
                        false: fn (Builder $query) => $query->whereNull('archived_at'),
                        blank: fn (Builder $query) => $query,
                    ),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir')->iconButton(),
                ActionGroup::make([
                    PasteFullTextAction::make(),
                    RerunAnalysisAction::make(),
                    ArchiveOfferAction::archive(),
                    ArchiveOfferAction::restore(),
                ]),
            ]);
    }
}
