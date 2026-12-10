<?php

namespace App\Filament\Resources\ProfileRevisions\Schemas;

use App\Models\ProfileRevision;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class ProfileRevisionInfolist
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('created_at')
                            ->label('Date')
                            ->dateTime('d/m/Y à H:i'),
                        TextEntry::make('subject_type')
                            ->label('Partie du profil')
                            ->formatStateUsing(fn (ProfileRevision $record): string => $record->subjectTypeLabel()),
                        TextEntry::make('subject_label')
                            ->label('Élément'),
                        TextEntry::make('event')
                            ->label('Changement')
                            ->badge(),
                    ]),
                Section::make('Avant et après')
                    ->schema([
                        ViewEntry::make('changes')
                            ->hiddenLabel()
                            ->view('filament.profile-revision-changes'),
                    ]),
            ]);
    }
}
