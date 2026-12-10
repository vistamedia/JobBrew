<?php

namespace App\Filament\Resources\CvVersions\Tables;

use App\Models\CvVersion;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class CvVersionsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->paginated(false)
            ->columns([
                TextColumn::make('name')
                    ->label('Nom')
                    ->weight('medium')
                    ->description(fn (CvVersion $record): ?string => $record->title),
                TextColumn::make('key')
                    ->label('Identifiant')
                    ->fontFamily('mono')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('target_roles')
                    ->label('Postes visés')
                    ->badge()
                    ->wrap(),
                IconColumn::make('has_file')
                    ->label('PDF')
                    ->boolean()
                    ->state(fn (CvVersion $record): bool => $record->fileExists()),
            ])
            ->recordActions([
                Action::make('download')
                    ->label('Télécharger')
                    ->icon(Heroicon::OutlinedArrowDownTray)
                    ->visible(fn (CvVersion $record): bool => $record->fileExists())
                    ->action(fn (CvVersion $record): StreamedResponse => Storage::disk('local')->download($record->file_path)),
                // Deleting stays available on the edit page.
                EditAction::make(),
            ]);
    }
}
