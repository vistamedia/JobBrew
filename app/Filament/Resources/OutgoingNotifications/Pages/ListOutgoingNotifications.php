<?php

namespace App\Filament\Resources\OutgoingNotifications\Pages;

use App\Enums\NotificationChannel;
use App\Filament\Actions\NotificationActions;
use App\Filament\Resources\OutgoingNotifications\OutgoingNotificationResource;
use App\Notifications\NotificationSettings;
use Filament\Resources\Pages\ListRecords;

class ListOutgoingNotifications extends ListRecords
{
    protected static string $resource = OutgoingNotificationResource::class;

    protected static ?string $title = 'Notifications';

    protected static ?string $breadcrumb = 'Journal';

    public function getSubheading(): string
    {
        $settings = NotificationSettings::current();

        return 'Alertes des offres « Oui », résumés de passage, relances et limites de l\'IA, envoyés par n8n. Canaux : '
            .NotificationChannel::labels($settings->channels).' ; plage silencieuse : '.$settings->quietHoursLabel().' (réglages dans « Paramètres »).';
    }

    protected function getHeaderActions(): array
    {
        return [
            NotificationActions::test(),
        ];
    }
}
