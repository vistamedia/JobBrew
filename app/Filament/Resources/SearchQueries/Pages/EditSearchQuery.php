<?php

namespace App\Filament\Resources\SearchQueries\Pages;

use App\Filament\Resources\SearchQueries\SearchQueryResource;
use Filament\Resources\Pages\EditRecord;

class EditSearchQuery extends EditRecord
{
    protected static string $resource = SearchQueryResource::class;

    protected static ?string $title = 'Recherche France Travail';

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
