<?php

namespace App\Filament\Resources\Offers\Schemas;

use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Manual entry of an offer: link, title, company, place and text (specification).
 */
class OfferForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(2)
                    ->schema([
                        TextInput::make('url')
                            ->label('Lien de l\'offre')
                            ->url()
                            ->maxLength(2000)
                            ->columnSpanFull(),
                        TextInput::make('title')
                            ->label('Intitulé')
                            ->required()
                            ->maxLength(512),
                        TextInput::make('company')
                            ->label('Entreprise')
                            ->maxLength(255),
                        TextInput::make('location')
                            ->label('Lieu')
                            ->helperText('Ville, ou « Télétravail complet ».')
                            ->maxLength(255),
                        TextInput::make('contract_type')
                            ->label('Contrat')
                            ->maxLength(64),
                        Textarea::make('text')
                            ->label('Texte de l\'offre')
                            ->helperText('Collez le texte complet, tel quel : il est conservé sans modification.')
                            ->required()
                            ->rows(14)
                            ->columnSpanFull(),
                    ]),
            ]);
    }
}
