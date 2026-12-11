<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Channel of a notification, delivered by n8n (decision 0061): e-mail by
 * default, plus Telegram or ntfy on the phone if Emmanuel chooses.
 */
enum NotificationChannel: string implements HasLabel
{
    case Email = 'email';
    case Telegram = 'telegram';
    case Ntfy = 'ntfy';

    public function getLabel(): string
    {
        return match ($this) {
            self::Email => 'E-mail',
            self::Telegram => 'Telegram',
            self::Ntfy => 'ntfy',
        };
    }

    /**
     * @param  list<string>  $values
     * @return list<self>
     */
    public static function fromValues(array $values): array
    {
        return array_values(array_filter(array_map(fn (mixed $value): ?self => is_string($value) ? self::tryFrom($value) : null, $values)));
    }

    /**
     * @param  list<self>  $channels
     */
    public static function labels(array $channels): string
    {
        return $channels === [] ? 'aucun canal' : implode(', ', array_map(fn (self $channel): string => $channel->getLabel(), $channels));
    }
}
