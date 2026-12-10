<?php

namespace App\Filament\Resources\Experiences\Schemas;

use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class ExperienceForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(3)
            ->components([
                TextInput::make('period')
                    ->label('Période')
                    ->placeholder('2019 – 2022')
                    ->required()
                    ->maxLength(255),
                TextInput::make('role')
                    ->label('Poste')
                    ->required()
                    ->maxLength(255),
                TextInput::make('organisation')
                    ->label('Organisation')
                    ->required()
                    ->maxLength(255),
                Repeater::make('achievements')
                    ->label('Réalisations et preuves')
                    ->simple(
                        Textarea::make('achievement')
                            ->label('Réalisation')
                            ->rows(2)
                            ->required(),
                    )
                    ->addActionLabel('Ajouter une réalisation')
                    ->reorderable()
                    ->defaultItems(1)
                    ->columnSpanFull(),
            ]);
    }
}
