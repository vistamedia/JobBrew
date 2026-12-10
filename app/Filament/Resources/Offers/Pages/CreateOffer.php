<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Filament\Resources\Offers\OfferResource;
use App\Ingestion\IncomingOffer;
use App\Ingestion\IngestOutcome;
use App\Ingestion\OfferIngestor;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * Manual entry: the offer follows the same processing as the other sources,
 * so an offer already known only gets the pasted text and a new sighting.
 */
class CreateOffer extends CreateRecord
{
    protected static string $resource = OfferResource::class;

    protected static ?string $title = 'Saisir une offre';

    protected static ?string $breadcrumb = 'Saisir';

    protected static bool $canCreateAnother = false;

    private ?IngestOutcome $outcome = null;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $result = app(OfferIngestor::class)->ingest(new IncomingOffer(
            source: SourceType::Manual,
            title: trim((string) $data['title']),
            url: blank($data['url'] ?? null) ? null : trim($data['url']),
            company: blank($data['company'] ?? null) ? null : trim($data['company']),
            location: blank($data['location'] ?? null) ? null : trim($data['location']),
            contractType: blank($data['contract_type'] ?? null) ? null : trim($data['contract_type']),
            description: (string) $data['text'],
            descriptionSource: OfferTextSource::Paste,
        ));

        $this->outcome = $result->outcome;

        return $result->offer;
    }

    protected function getCreatedNotificationTitle(): ?string
    {
        return $this->outcome === IngestOutcome::Created
            ? 'Offre enregistrée'
            : 'Offre déjà connue : le texte a été ajouté à la fiche existante';
    }

    protected function getRedirectUrl(): string
    {
        return OfferResource::getUrl('view', ['record' => $this->getRecord()]);
    }
}
