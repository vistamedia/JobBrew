<?php

namespace App\Filament\Resources\Runs\RelationManagers;

use App\Models\SearchResult;
use App\Robot\ListingDecision;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Offers the France Travail robot saw for the first time during the run, and
 * why it read their page or not (decision 0045).
 */
class SearchResultsRelationManager extends RelationManager
{
    protected static string $relationship = 'searchResults';

    protected static ?string $title = 'Offres vues par le robot';

    public function isReadOnly(): bool
    {
        return true;
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('title')
            ->defaultSort('id')
            ->modelLabel('offre vue')
            ->pluralModelLabel('offres vues')
            ->columns([
                TextColumn::make('title')
                    ->label('Intitulé')
                    ->description(fn (SearchResult $record): ?string => $record->company)
                    ->url(fn (SearchResult $record): string => rtrim((string) config('jobbrew.france_travail.site_url'), '/').'/offres/recherche/detail/'.rawurlencode($record->external_id), shouldOpenInNewTab: true)
                    ->wrap()
                    ->searchable(),
                TextColumn::make('location')
                    ->label('Lieu')
                    ->placeholder('—'),
                TextColumn::make('published_label')
                    ->label('Publication')
                    ->placeholder('—'),
                TextColumn::make('decision')
                    ->label('Décision')
                    ->badge(),
                TextColumn::make('reason')
                    ->label('Raison')
                    ->description(fn (SearchResult $record): ?string => $record->error)
                    ->wrap(),
            ])
            ->filters([
                SelectFilter::make('decision')
                    ->label('Décision')
                    ->options(ListingDecision::class),
            ]);
    }
}
