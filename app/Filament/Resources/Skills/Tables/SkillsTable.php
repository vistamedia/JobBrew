<?php

namespace App\Filament\Resources\Skills\Tables;

use App\Enums\SkillLevel;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class SkillsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('position')
            ->reorderable('position')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Compétence')
                    ->weight('medium')
                    ->searchable(),
                TextColumn::make('level')
                    ->label('Niveau')
                    ->badge(),
                TextColumn::make('proof')
                    ->label('Preuve')
                    ->wrap()
                    ->limit(140),
            ])
            ->filters([
                SelectFilter::make('level')
                    ->label('Niveau')
                    ->options(SkillLevel::class),
            ])
            ->recordActions([
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }
}
