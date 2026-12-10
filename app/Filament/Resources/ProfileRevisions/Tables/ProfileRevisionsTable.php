<?php

namespace App\Filament\Resources\ProfileRevisions\Tables;

use App\Enums\RevisionEvent;
use App\Filament\Resources\ProfileRevisions\RestoreRevisionAction;
use App\Models\ProfileRevision;
use Filament\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class ProfileRevisionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->emptyStateHeading('Aucune modification pour l\'instant')
            ->emptyStateDescription('Chaque modification ou suppression dans le profil maître gardera ici la version précédente.')
            ->columns([
                TextColumn::make('created_at')
                    ->label('Date')
                    ->dateTime('d/m/Y à H:i'),
                TextColumn::make('subject_type')
                    ->label('Partie du profil')
                    ->formatStateUsing(fn (ProfileRevision $record): string => $record->subjectTypeLabel()),
                TextColumn::make('subject_label')
                    ->label('Élément')
                    ->weight('medium')
                    ->searchable(),
                TextColumn::make('event')
                    ->label('Changement')
                    ->badge(),
                TextColumn::make('changed_fields')
                    ->label('Champs')
                    ->state(fn (ProfileRevision $record): string => implode(', ', array_map(
                        fn (string $field): string => ProfileRevisionFieldLabel::for($field),
                        array_keys($record->old_values ?? []),
                    ))),
            ])
            ->filters([
                SelectFilter::make('subject_type')
                    ->label('Partie du profil')
                    ->options(ProfileRevision::SUBJECT_LABELS),
                SelectFilter::make('event')
                    ->label('Changement')
                    ->options(RevisionEvent::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Comparer'),
                RestoreRevisionAction::make(),
            ]);
    }
}
