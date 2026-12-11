<?php

namespace App\Filament\Resources\Applications\Pages;

use App\Filament\Resources\Applications\ApplicationActions;
use App\Filament\Resources\Applications\ApplicationResource;
use App\Tracking\ApplicationTracker;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;

/**
 * "Candidatures", as a list (decision 0071).
 */
class ListApplications extends ListRecords
{
    protected static string $resource = ApplicationResource::class;

    protected static ?string $title = 'Candidatures';

    protected static ?string $breadcrumb = 'Liste';

    public function getSubheading(): string
    {
        return 'Suivi de chaque candidature, de « À valider » à la réponse. JobBrew n\'envoie rien : vous envoyez vous-même, puis vous notez l\'envoi ; la relance est prévue '.ApplicationTracker::followUpDays().' jours plus tard.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('board')
                ->label('Tableau Kanban')
                ->icon(Heroicon::OutlinedViewColumns)
                ->color('gray')
                ->url(ApplicationResource::getUrl('board')),
            ApplicationActions::export(),
        ];
    }
}
