<?php

namespace App\Notifications;

use App\Enums\NotificationChannel;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Notification settings chosen in "Paramètres" (decisions 0061 and 0063):
 * channels, where each one goes, and the quiet hours.
 */
final readonly class NotificationSettings
{
    public const string DEFAULT_NTFY_SERVER = 'https://ntfy.sh';

    public const string TIME_PATTERN = '/^([01]\d|2[0-3]):[0-5]\d$/';

    public const string TOPIC_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    /**
     * @param  list<NotificationChannel>  $channels
     */
    public function __construct(
        public array $channels,
        public string $email,
        public string $telegramChatId,
        public string $ntfyServer,
        public string $ntfyTopic,
        public ?string $quietStart,
        public ?string $quietEnd,
    ) {}

    public static function current(): self
    {
        $start = Setting::string(Setting::QUIET_HOURS_START);
        $end = Setting::string(Setting::QUIET_HOURS_END);

        return new self(
            channels: NotificationChannel::fromValues((array) Setting::valueOf(Setting::NOTIFICATION_CHANNELS, [NotificationChannel::Email->value])),
            email: Setting::string(Setting::NOTIFICATION_EMAIL),
            telegramChatId: Setting::string(Setting::TELEGRAM_CHAT_ID),
            ntfyServer: rtrim(Setting::string(Setting::NTFY_SERVER) ?: self::DEFAULT_NTFY_SERVER, '/'),
            ntfyTopic: Setting::string(Setting::NTFY_TOPIC),
            quietStart: preg_match(self::TIME_PATTERN, $start) === 1 ? $start : null,
            quietEnd: preg_match(self::TIME_PATTERN, $end) === 1 ? $end : null,
        );
    }

    /**
     * Address the e-mails go to: the one of the settings, or the address of the JobBrew account.
     */
    public function emailAddress(): string
    {
        return $this->email !== '' ? $this->email : (string) User::query()->orderBy('id')->value('email');
    }

    /**
     * Why a channel cannot be used with these settings, in French; null when it can.
     */
    public function missing(NotificationChannel $channel): ?string
    {
        return match ($channel) {
            NotificationChannel::Email => filter_var($this->emailAddress(), FILTER_VALIDATE_EMAIL) === false
                ? 'Aucune adresse e-mail : réglez-la dans « Paramètres ».'
                : null,
            NotificationChannel::Telegram => $this->telegramChatId === ''
                ? 'Aucun numéro de conversation Telegram : réglez-le dans « Paramètres ».'
                : null,
            NotificationChannel::Ntfy => preg_match(self::TOPIC_PATTERN, $this->ntfyTopic) !== 1
                ? 'Aucun sujet ntfy valable : réglez-le dans « Paramètres ».'
                : null,
        };
    }

    public function hasQuietHours(): bool
    {
        return $this->quietStart !== null && $this->quietEnd !== null && $this->quietStart !== $this->quietEnd;
    }

    /**
     * Whether a moment falls within the quiet hours: [start, end[, across midnight when start > end.
     */
    public function isQuiet(CarbonInterface $at): bool
    {
        if (! $this->hasQuietHours()) {
            return false;
        }

        $time = $at->format('H:i');

        return $this->quietStart < $this->quietEnd
            ? $time >= $this->quietStart && $time < $this->quietEnd
            : $time >= $this->quietStart || $time < $this->quietEnd;
    }

    public function quietHoursLabel(): string
    {
        return $this->hasQuietHours()
            ? 'de '.self::frenchTime((string) $this->quietStart).' à '.self::frenchTime((string) $this->quietEnd)
            : 'aucune';
    }

    /**
     * "07:00" reads "7 h", "21:30" reads "21 h 30".
     */
    public static function frenchTime(string $time): string
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $hours.' h'.($minutes > 0 ? ' '.str_pad((string) $minutes, 2, '0', STR_PAD_LEFT) : '');
    }
}
