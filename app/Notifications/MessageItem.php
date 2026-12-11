<?php

namespace App\Notifications;

/**
 * One offer or application listed in a notification: its title, a few lines,
 * the link to the original offer and the link to its JobBrew page.
 */
final readonly class MessageItem
{
    /**
     * @param  list<string>  $details
     */
    public function __construct(
        public string $title,
        public array $details = [],
        public ?string $url = null,
        public ?string $appUrl = null,
    ) {}

    /**
     * @return array{title: string, details: list<string>, url: ?string, app_url: ?string}
     */
    public function toArray(): array
    {
        return ['title' => $this->title, 'details' => $this->details, 'url' => $this->url, 'app_url' => $this->appUrl];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            title: (string) ($data['title'] ?? ''),
            details: array_values(array_map('strval', (array) ($data['details'] ?? []))),
            url: isset($data['url']) && is_string($data['url']) ? $data['url'] : null,
            appUrl: isset($data['app_url']) && is_string($data['app_url']) ? $data['app_url'] : null,
        );
    }
}
