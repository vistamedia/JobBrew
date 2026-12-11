<?php

namespace App\Filament\Resources\OutgoingNotifications\Pages;

use App\Filament\Actions\NotificationActions;
use App\Filament\Resources\OutgoingNotifications\OutgoingNotificationResource;
use App\Models\OutgoingNotification;
use Filament\Resources\Pages\ViewRecord;

class ViewOutgoingNotification extends ViewRecord
{
    protected static string $resource = OutgoingNotificationResource::class;

    protected static ?string $breadcrumb = 'Notification';

    public function getTitle(): string
    {
        return $this->getRecord()->title;
    }

    protected function resolveRecord(int|string $key): OutgoingNotification
    {
        return OutgoingNotification::query()->with('offer')->findOrFail($key);
    }

    protected function getHeaderActions(): array
    {
        return [
            NotificationActions::sendNow()->record($this->getRecord()),
            NotificationActions::resend()->record($this->getRecord()),
        ];
    }
}
