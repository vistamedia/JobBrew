<?php

namespace App\Filament\Resources\Runs\Pages;

use App\Filament\Actions\RunNowAction;
use App\Filament\Resources\Runs\RunResource;
use App\Runs\RunSchedule;
use Filament\Resources\Pages\ListRecords;

class ListRuns extends ListRecords
{
    protected static string $resource = RunResource::class;

    protected static ?string $title = 'Passages';

    protected static ?string $breadcrumb = 'Journal';

    public function getSubheading(): string
    {
        $next = RunSchedule::fromSettings()->nextSlot(now());

        return 'Chaque passage lit France Travail et les alertes Gmail depuis le dernier passage réussi. '
            .($next === null ? 'Aucun horaire n\'est réglé dans les paramètres.' : 'Prochain passage planifié : '.$next->translatedFormat('l j F à H:i').'.');
    }

    protected function getHeaderActions(): array
    {
        return [
            RunNowAction::make(),
        ];
    }
}
