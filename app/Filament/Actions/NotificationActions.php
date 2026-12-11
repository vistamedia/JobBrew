<?php

namespace App\Filament\Actions;

use App\Enums\NotificationChannel;
use App\Enums\NotificationStatus;
use App\Models\OutgoingNotification;
use App\N8n\N8nException;
use App\Notifications\Notifier;
use Closure;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * Actions on the notifications (decision 0064): send a test, send at once a
 * notification held by the quiet hours, send again on the failed channels.
 * Each one waits for n8n's answer and shows the result of every channel.
 */
final class NotificationActions
{
    public static function test(string $name = 'sendTest', ?Closure $before = null): Action
    {
        return Action::make($name)
            ->label('Envoyer un essai')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->action(function () use ($before): void {
                if ($before !== null) {
                    $before();
                }

                try {
                    $notification = app(Notifier::class)->sendTest();
                } catch (N8nException $exception) {
                    self::unreachable($exception);

                    return;
                }

                self::report($notification, 'Essai envoyé');
            });
    }

    public static function sendNow(): Action
    {
        return Action::make('sendNow')
            ->label('Envoyer maintenant')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->visible(fn (OutgoingNotification $record): bool => in_array($record->status, [NotificationStatus::Held, NotificationStatus::Pending], true))
            ->requiresConfirmation()
            ->modalDescription('Cette notification attend la fin de la plage silencieuse, ou que n8n la prenne. Elle part tout de suite sur les canaux choisis dans « Paramètres ».')
            ->action(function (OutgoingNotification $record): void {
                $record->update(['status' => NotificationStatus::Pending]);
                self::deliver($record);
            });
    }

    public static function resend(): Action
    {
        return Action::make('resend')
            ->label('Renvoyer')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (OutgoingNotification $record): bool => $record->canBeResent())
            ->requiresConfirmation()
            ->modalDescription(fn (OutgoingNotification $record): string => 'Elle repart seulement sur les canaux en échec : '.NotificationChannel::labels($record->failedChannels()).'.')
            ->action(fn (OutgoingNotification $record) => self::deliver($record, $record->failedChannels() ?: null));
    }

    /**
     * @param  list<NotificationChannel>|null  $only
     */
    private static function deliver(OutgoingNotification $record, ?array $only = null): void
    {
        try {
            app(Notifier::class)->deliver($record, $only);
        } catch (N8nException $exception) {
            $record->update(['status' => NotificationStatus::Pending, 'error' => $exception->getMessage()]);
            self::unreachable($exception);

            return;
        }

        self::report($record->refresh(), 'Notification envoyée');
    }

    private static function report(OutgoingNotification $notification, string $title): void
    {
        $lines = implode("\n", $notification->resultLines());

        Notification::make()
            ->title(match ($notification->status) {
                NotificationStatus::Sent => $title,
                NotificationStatus::Partial => $title.' en partie',
                default => 'Notification non envoyée',
            })
            ->body($lines !== '' ? $lines : $notification->error)
            ->status(match ($notification->status) {
                NotificationStatus::Sent => 'success',
                NotificationStatus::Partial => 'warning',
                default => 'danger',
            })
            ->persistent($notification->status !== NotificationStatus::Sent)
            ->send();
    }

    private static function unreachable(N8nException $exception): void
    {
        Notification::make()
            ->title('n8n n\'a pas pris la notification')
            ->body($exception->getMessage())
            ->danger()
            ->persistent()
            ->send();
    }
}
