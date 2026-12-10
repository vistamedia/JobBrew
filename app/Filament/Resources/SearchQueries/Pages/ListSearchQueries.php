<?php

namespace App\Filament\Resources\SearchQueries\Pages;

use App\Filament\Resources\SearchQueries\SearchQueryResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSearchQueries extends ListRecords
{
    protected static string $resource = SearchQueryResource::class;

    protected static ?string $title = 'Recherches France Travail';

    protected static ?string $breadcrumb = 'Liste';

    protected ?string $subheading = 'Lancées par le robot à chaque passage. Une recherche se désactive ; elle n\'est jamais supprimée.';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Nouvelle recherche'),
        ];
    }
}
