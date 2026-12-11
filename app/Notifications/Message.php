<?php

namespace App\Notifications;

/**
 * A notification as Laravel writes it, before it is rendered for each channel
 * (decision 0061): a title, a few lines, the offers or applications it is
 * about, and two links: the original offer, useful everywhere, and the
 * JobBrew page, which works on Emmanuel's computer only.
 */
final readonly class Message
{
    /**
     * @param  list<string>  $lines
     * @param  list<MessageItem>  $items
     * @param  list<string>  $footer
     */
    public function __construct(
        public string $title,
        public array $lines = [],
        public array $items = [],
        public array $footer = [],
        public ?string $url = null,
        public ?string $appUrl = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'title' => $this->title,
            'lines' => $this->lines,
            'items' => array_map(fn (MessageItem $item): array => $item->toArray(), $this->items),
            'footer' => $this->footer,
            'url' => $this->url,
            'app_url' => $this->appUrl,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: (string) ($data['title'] ?? ''),
            lines: array_values(array_map('strval', (array) ($data['lines'] ?? []))),
            items: array_values(array_map(fn (mixed $item): MessageItem => MessageItem::fromArray((array) $item), (array) ($data['items'] ?? []))),
            footer: array_values(array_map('strval', (array) ($data['footer'] ?? []))),
            url: isset($data['url']) && is_string($data['url']) ? $data['url'] : null,
            appUrl: isset($data['app_url']) && is_string($data['app_url']) ? $data['app_url'] : null,
        );
    }
}
