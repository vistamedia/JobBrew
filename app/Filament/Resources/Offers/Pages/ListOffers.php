<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Resources\Offers\OfferResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListOffers extends ListRecords
{
    protected static string $resource = OfferResource::class;

    protected static ?string $title = 'Offres';

    protected static ?string $breadcrumb = 'Liste';

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Saisir une offre')
                ->icon(Heroicon::OutlinedPencilSquare),
        ];
    }
}
