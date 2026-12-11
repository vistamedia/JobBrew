<?php

namespace App\Filament\Resources\Offers\Pages;

use App\Ai\AiAvailability;
use App\Enums\AnalysisStatus;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\Offer;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

class ListOffers extends ListRecords
{
    protected static string $resource = OfferResource::class;

    protected static ?string $title = 'Offres';

    protected static ?string $breadcrumb = 'Liste';

    /**
     * Warns when offers wait for their analysis and no call can go out
     * (driver not configured, daily cap, monthly budget, pause asked by Claude).
     */
    public function getSubheading(): ?string
    {
        $pending = Offer::query()->where('analysis_status', AnalysisStatus::Pending)->whereNull('archived_at')->count();

        if ($pending === 0) {
            return null;
        }

        $blocker = app(AiAvailability::class)->blocker();

        return $blocker === null ? null : ($pending === 1 ? '1 offre attend' : "{$pending} offres attendent").' l\'analyse. '.$blocker;
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Saisir une offre')
                ->icon(Heroicon::OutlinedPencilSquare),
        ];
    }
}
