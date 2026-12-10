<?php

namespace App\Filament\Resources\Experiences\Tables;

use App\Models\Experience;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ExperiencesTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('period')
                    ->label('Période'),
                TextColumn::make('role')
                    ->label('Poste')
                    ->weight('medium')
                    ->searchable(),
                TextColumn::make('organisation')
                    ->label('Organisation')
                    ->searchable(),
                TextColumn::make('achievements_count')
                    ->label('Réalisations')
                    ->state(fn (Experience $record): int => count($record->achievements ?? [])),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
