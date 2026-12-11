<?php

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Jobs\SendNotification;
use App\Models\OutgoingNotification;
use App\N8n\N8nException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Str;

/**
 * Creates and delivers the notifications sent to Emmanuel (decisions 0061 to 0063).
 *
 * - One notification per dedupe key, ever: a replayed job sends nothing twice.
 * - Created during the quiet hours: held, then released at the start of the
 *   first run outside them.
 * - Otherwise queued at once (SendNotification, "default" queue, before the
 *   analyses of the "ai" queue).
 * - Delivered by n8n: the channels are read in the settings when sending, and
 *   the answer of each channel is kept.
 */
final class Notifier
{
    public function __construct(
        private readonly NotificationTransport $transport,
        private readonly MessageRenderer $renderer,
    ) {}

    /**
     * The notification of this key, created now; null when it already exists.
     */
    public function notify(NotificationKind $kind, string $key, Message $message, ?int $offerId = null, ?int $runId = null): ?OutgoingNotification
    {
        if (OutgoingNotification::query()->where('dedupe_key', $key)->exists()) {
            return null;
        }

        $settings = NotificationSettings::current();
        $held = $kind->respectsQuietHours() && $settings->isQuiet(now());

        try {
            $notification = OutgoingNotification::query()->create([
                'kind' => $kind,
                'dedupe_key' => $key,
                'offer_id' => $offerId,
                'run_id' => $runId,
                'title' => Str::limit($message->title, 250),
                'message' => $message->toArray(),
                'channels' => array_map(fn (NotificationChannel $channel): string => $channel->value, $settings->channels),
                'status' => $held ? NotificationStatus::Held : NotificationStatus::Pending,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }

        if (! $held) {
            SendNotification::dispatch($notification->id)->afterCommit();
        }

        return $notification;
    }

    /**
     * Sends the notifications held during the quiet hours, unless they still hold.
     *
     * @return int notifications released
     */
    public function releaseHeld(): int
    {
        if (NotificationSettings::current()->isQuiet(now())) {
            return 0;
        }

        $released = 0;

        OutgoingNotification::query()->where('status', NotificationStatus::Held)->orderBy('id')->pluck('id')
            ->each(function (int $id) use (&$released): void {
                if (OutgoingNotification::query()->whereKey($id)->where('status', NotificationStatus::Held)->update(['status' => NotificationStatus::Pending]) === 1) {
                    SendNotification::dispatch($id)->afterCommit();
                    $released++;
                }
            });

        return $released;
    }

    /**
     * A test notification, delivered at once whatever the time, for the settings screen.
     *
     * @throws N8nException
     */
    public function sendTest(): OutgoingNotification
    {
        $settings = NotificationSettings::current();
        $notification = OutgoingNotification::query()->create([
            'kind' => NotificationKind::Test,
            'dedupe_key' => 'test:'.Str::uuid7(),
            'title' => 'Essai des notifications',
            'message' => (new Message(
                title: 'Essai des notifications',
                lines: [
                    'Cette notification d\'essai a été envoyée depuis JobBrew le '.now()->format('d/m/Y à H:i').'.',
                    'Canaux choisis : '.NotificationChannel::labels($settings->channels).'.',
                    'Plage silencieuse : '.$settings->quietHoursLabel().'.',
                ],
                appUrl: url('/parametres'),
            ))->toArray(),
            'channels' => array_map(fn (NotificationChannel $channel): string => $channel->value, $settings->channels),
            'status' => NotificationStatus::Pending,
        ]);

        $this->deliver($notification);

        return $notification->refresh();
    }

    /**
     * Delivers a notification now; with $only, on these channels only ("Renvoyer").
     *
     * @param  list<NotificationChannel>|null  $only
     *
     * @throws N8nException when n8n took nothing: the notification stays to be sent
     */
    public function deliver(OutgoingNotification $notification, ?array $only = null): void
    {
        $settings = NotificationSettings::current();
        $channels = $only ?? $settings->channels;
        $results = [];
        $deliverable = [];

        foreach ($channels as $channel) {
            $missing = $settings->missing($channel);

            if ($missing === null) {
                $deliverable[] = $channel;
            } else {
                $results[$channel->value] = ['ok' => false, 'error' => $missing];
            }
        }

        if ($deliverable !== []) {
            $notification->increment('attempts');
            $answer = $this->transport->deliver($this->payload($notification, $deliverable, $settings));

            foreach ($deliverable as $channel) {
                $results[$channel->value] = self::result($answer[$channel->value] ?? null);
            }
        }

        if ($only !== null) {
            $results = array_merge((array) $notification->results, $results);
            $channels = NotificationChannel::fromValues(array_keys($results));
        }

        $this->record($notification, $channels, $results);
    }

    /**
     * What n8n receives: the channels to use and, for each one, the text ready to send.
     *
     * @param  list<NotificationChannel>  $channels
     * @return array<string, mixed>
     */
    public function payload(OutgoingNotification $notification, array $channels, NotificationSettings $settings): array
    {
        $message = $notification->toMessage();
        $payload = [
            'notification_id' => $notification->id,
            'kind' => $notification->kind->value,
            'channels' => array_map(fn (NotificationChannel $channel): string => $channel->value, $channels),
        ];

        foreach ($channels as $channel) {
            $payload[$channel->value] = match ($channel) {
                NotificationChannel::Email => [
                    'from' => 'JobBrew <'.$settings->emailAddress().'>',
                    'to' => $settings->emailAddress(),
                    'subject' => $this->renderer->subject($message),
                    'text' => $this->renderer->text($message),
                    'html' => $this->renderer->html($message),
                ],
                NotificationChannel::Telegram => [
                    'chat_id' => $settings->telegramChatId,
                    'text' => $this->renderer->telegram($message),
                ],
                NotificationChannel::Ntfy => [
                    'server' => $settings->ntfyServer,
                    'body' => ['topic' => $settings->ntfyTopic, ...$this->renderer->ntfy($message, $notification->kind)],
                ],
            };
        }

        return $payload;
    }

    /**
     * @param  list<NotificationChannel>  $channels
     * @param  array<string, array{ok: bool, error?: string}>  $results
     */
    private function record(OutgoingNotification $notification, array $channels, array $results): void
    {
        $delivered = count(array_filter($results, fn (array $result): bool => $result['ok']));
        $errors = collect($results)
            ->reject(fn (array $result): bool => $result['ok'])
            ->map(fn (array $result, string $channel): string => (NotificationChannel::tryFrom($channel)?->getLabel() ?? $channel).' : '.($result['error'] ?? 'erreur sans message'))
            ->implode("\n");

        $notification->update([
            'channels' => array_map(fn (NotificationChannel $channel): string => $channel->value, $channels),
            'results' => $results,
            'status' => match (true) {
                $results === [] || $delivered === 0 => NotificationStatus::Failed,
                $delivered === count($results) => NotificationStatus::Sent,
                default => NotificationStatus::Partial,
            },
            'error' => $results === [] ? 'Aucun canal de notification n\'est choisi dans « Paramètres ».' : ($errors !== '' ? $errors : null),
            'sent_at' => $delivered > 0 ? ($notification->sent_at ?? now()) : $notification->sent_at,
        ]);
    }

    /**
     * @return array{ok: bool, error?: string}
     */
    private static function result(mixed $answer): array
    {
        if (! is_array($answer)) {
            return ['ok' => false, 'error' => 'n8n n\'a rien répondu pour ce canal.'];
        }

        if (($answer['ok'] ?? false) === true) {
            return ['ok' => true];
        }

        $error = $answer['error'] ?? null;

        return ['ok' => false, 'error' => Str::limit(is_string($error) && $error !== '' ? $error : (string) json_encode($error, JSON_UNESCAPED_UNICODE), 1000)];
    }
}
