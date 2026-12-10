<?php

namespace App\Filament\Resources\ProfileRevisions\Pages;

use App\Filament\Resources\ProfileRevisions\ProfileRevisionResource;
use App\Filament\Resources\ProfileRevisions\RestoreRevisionAction;
use Filament\Resources\Pages\ViewRecord;

class ViewProfileRevision extends ViewRecord
{
    protected static string $resource = ProfileRevisionResource::class;

    public function getTitle(): string
    {
        return 'Changement du '.$this->getRecord()->created_at->format('d/m/Y à H:i');
    }

    protected function getHeaderActions(): array
    {
        return [
            RestoreRevisionAction::make(),
        ];
    }
}
