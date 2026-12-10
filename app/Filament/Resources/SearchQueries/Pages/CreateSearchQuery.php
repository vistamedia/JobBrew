<?php

namespace App\Filament\Resources\SearchQueries\Pages;

use App\Filament\Resources\SearchQueries\SearchQueryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateSearchQuery extends CreateRecord
{
    protected static string $resource = SearchQueryResource::class;

    protected static ?string $title = 'Nouvelle recherche France Travail';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
