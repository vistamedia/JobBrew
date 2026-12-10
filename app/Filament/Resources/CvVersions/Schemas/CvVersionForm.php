<?php

namespace App\Filament\Resources\CvVersions\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;

class CvVersionForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                TextInput::make('name')
                    ->label('Nom')
                    ->required()
                    ->maxLength(255),
                TextInput::make('key')
                    ->label('Identifiant')
                    ->helperText('Utilisé par les postes visés et les recommandations (par exemple developer, sme, ats). Il ne change plus après la création.')
                    ->required()
                    ->alphaDash()
                    ->maxLength(32)
                    ->unique(ignoreRecord: true)
                    ->disabledOn('edit'),
                TextInput::make('title')
                    ->label('Titre en haut du CV')
                    ->maxLength(255),
                TagsInput::make('target_roles')
                    ->label('Postes visés')
                    ->placeholder('Ajouter un poste'),
                Textarea::make('audience')
                    ->label('Public visé')
                    ->rows(2)
                    ->columnSpanFull(),
                FileUpload::make('file_path')
                    ->label('Fichier PDF')
                    ->helperText('Rangé dans storage/app/private/cv, jamais versionné. Un nouveau fichier ne supprime pas l\'ancien.')
                    ->disk('local')
                    ->directory('cv')
                    ->visibility('private')
                    ->preserveFilenames()
                    ->acceptedFileTypes(['application/pdf'])
                    ->maxSize(10240)
                    ->columnSpanFull(),
            ]);
    }
}
