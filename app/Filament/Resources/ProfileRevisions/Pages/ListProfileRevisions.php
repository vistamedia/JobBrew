<?php

namespace App\Filament\Resources\ProfileRevisions\Pages;

use App\Filament\Resources\ProfileRevisions\ProfileRevisionResource;
use Filament\Resources\Pages\ListRecords;

class ListProfileRevisions extends ListRecords
{
    protected static ?string $title = 'Historique du profil';

    protected static string $resource = ProfileRevisionResource::class;

    protected ?string $subheading = 'Chaque modification du profil maître garde ici la version précédente.';
}
