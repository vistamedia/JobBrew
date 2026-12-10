<?php

namespace App\Filament\Resources\AlertEmails\Pages;

use App\Filament\Resources\AlertEmails\AlertEmailResource;
use App\Models\AlertEmail;
use Filament\Resources\Pages\ViewRecord;

class ViewAlertEmail extends ViewRecord
{
    protected static string $resource = AlertEmailResource::class;

    protected static ?string $breadcrumb = 'E-mail';

    public function getTitle(): string
    {
        return $this->getRecord()->subject ?: 'E-mail sans objet';
    }

    protected function resolveRecord(int|string $key): AlertEmail
    {
        return AlertEmail::query()->with('offers')->findOrFail($key);
    }
}
