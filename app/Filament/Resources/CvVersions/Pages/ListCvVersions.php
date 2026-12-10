<?php

namespace App\Filament\Resources\CvVersions\Pages;

use App\Filament\Resources\CvVersions\CvVersionResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListCvVersions extends ListRecords
{
    protected static ?string $title = 'Versions du CV';

    protected static string $resource = CvVersionResource::class;

    protected ?string $subheading = 'Chaque version vise un type de poste ; le dossier de réponse recommande la plus adaptée.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
