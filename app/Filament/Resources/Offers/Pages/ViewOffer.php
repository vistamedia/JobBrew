<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Filament\Resources\Offers\Actions\ArchiveOfferAction;
use App\Filament\Resources\Offers\Actions\PasteFullTextAction;
use App\Filament\Resources\Offers\Actions\RerunAnalysisAction;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\Offer;
use Filament\Resources\Pages\ViewRecord;

/**
 * Offer page: verdict and table of gaps, full text and its versions, sightings,
 * original e-mail or API response.
 */
class ViewOffer extends ViewRecord
{
    protected static string $resource = OfferResource::class;

    protected static ?string $breadcrumb = 'Fiche';

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    protected function resolveRecord(int|string $key): Offer
    {
        return Offer::query()
            ->with(['source', 'alertEmail', 'application', 'texts', 'sightings.source', 'analysisCall'])
            ->findOrFail($key);
    }

    protected function getHeaderActions(): array
    {
        return [
            PasteFullTextAction::make(),
            RerunAnalysisAction::make(),
            ArchiveOfferAction::archive(),
            ArchiveOfferAction::restore(),
        ];
    }
}
