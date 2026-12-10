<?php

namespace App\Filament\Resources\Skills\Schemas;

use App\Enums\SkillLevel;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class SkillForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Compétence')
                    ->required()
                    ->maxLength(255),
                Select::make('level')
                    ->label('Niveau')
                    ->options(SkillLevel::class)
                    ->required(),
                Textarea::make('proof')
                    ->label('Preuve')
                    ->helperText("Un fait vérifiable, cité tel quel par l'analyse et les lettres.")
                    ->rows(4)
                    ->columnSpanFull(),
            ]);
    }
}
