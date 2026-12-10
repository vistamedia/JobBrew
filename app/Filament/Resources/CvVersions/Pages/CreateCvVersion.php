<?php

namespace App\Filament\Resources\CvVersions\Pages;

use App\Filament\Resources\CvVersions\CvVersionResource;
use Filament\Resources\Pages\CreateRecord;

class CreateCvVersion extends CreateRecord
{
    protected static ?string $title = 'Nouvelle version du CV';

    protected static string $resource = CvVersionResource::class;

    protected function getRedirectUrl(): string
    {
        return $this->getResource()::getUrl('index');
    }
}
