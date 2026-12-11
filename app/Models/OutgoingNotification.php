<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Notifications\Message;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A notification sent to Emmanuel through the notify webhook of n8n
 * (decisions 0061 to 0063): created once per dedupe key, held during the quiet
 * hours, kept with the answer of each channel.
 */
#[Fillable(['kind', 'dedupe_key', 'offer_id', 'run_id', 'title', 'message', 'channels', 'status', 'results', 'attempts', 'error', 'sent_at'])]
class OutgoingNotification extends Model
{
    public function toMessage(): Message
    {
        return Message::fromArray((array) $this->getAttribute('message'));
    }

    /**
     * Channels used for the last sending.
     *
     * @return list<NotificationChannel>
     */
    public function channelList(): array
    {
        return NotificationChannel::fromValues((array) $this->channels);
    }

    /**
     * Channels that failed at the last sending.
     *
     * @return list<NotificationChannel>
     */
    public function failedChannels(): array
    {
        return array_values(array_filter(
            $this->channelList(),
            fn (NotificationChannel $channel): bool => ($this->results[$channel->value]['ok'] ?? false) !== true,
        ));
    }

    /**
     * Answer of each channel, in the order of the channels (MySQL sorts the keys of a JSON column).
     *
     * @return array<string, array{ok: bool, error?: string}>
     */
    public function orderedResults(): array
    {
        $results = (array) $this->results;
        $order = array_flip(array_map(fn (NotificationChannel $channel): string => $channel->value, NotificationChannel::cases()));
        uksort($results, fn (string $a, string $b): int => ($order[$a] ?? 99) <=> ($order[$b] ?? 99));

        return $results;
    }

    /**
     * One line per channel, in French: "E-mail : envoyé", "ntfy : échec, HTTP 429".
     *
     * @return list<string>
     */
    public function resultLines(): array
    {
        return array_values(array_map(
            fn (array $result, string $channel): string => (NotificationChannel::tryFrom($channel)?->getLabel() ?? $channel).' : '.($result['ok'] ? 'envoyé' : 'échec, '.($result['error'] ?? 'erreur sans message')),
            $this->orderedResults(),
            array_keys($this->orderedResults()),
        ));
    }

    public function canBeResent(): bool
    {
        return in_array($this->status, [NotificationStatus::Failed, NotificationStatus::Partial], true);
    }

    /** @return BelongsTo<Offer, $this> */
    public function offer(): BelongsTo
    {
        return $this->belongsTo(Offer::class);
    }

    /** @return BelongsTo<Run, $this> */
    public function run(): BelongsTo
    {
        return $this->belongsTo(Run::class);
    }

    protected function casts(): array
    {
        return [
            'kind' => NotificationKind::class,
            'status' => NotificationStatus::class,
            'message' => 'array',
            'channels' => 'array',
            'results' => 'array',
            'attempts' => 'integer',
            'sent_at' => 'datetime',
        ];
    }
}
