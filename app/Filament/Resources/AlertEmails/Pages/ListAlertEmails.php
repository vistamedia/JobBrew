<?php

namespace App\Filament\Resources\AlertEmails\Pages;

use App\Filament\Resources\AlertEmails\AlertEmailResource;
use Filament\Resources\Pages\ListRecords;

class ListAlertEmails extends ListRecords
{
    protected static string $resource = AlertEmailResource::class;

    protected static ?string $title = 'E-mails d\'alerte';

    protected static ?string $breadcrumb = 'Liste';

    protected ?string $subheading = 'Les e-mails du libellé Gmail « Offres », gardés en entier. Ils arrivent par n8n à chaque passage.';
}
