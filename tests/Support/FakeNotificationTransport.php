<?php

namespace Tests\Support;

use App\N8n\N8nException;
use App\Notifications\NotificationTransport;

/**
 * Stands for the notify webhook of n8n in the tests (decision 0062): records
 * every payload and answers "ok" on each channel, unless told otherwise.
 */
final class FakeNotificationTransport implements NotificationTransport
{
    /** @var list<array<string, mixed>> */
    public array $sent = [];

    /** @var array<string, string> channel => error */
    private array $failures = [];

    private ?N8nException $unreachable = null;

    public function deliver(array $payload): array
    {
        if ($this->unreachable !== null) {
            throw $this->unreachable;
        }

        $this->sent[] = $payload;
        $results = [];

        foreach ((array) $payload['channels'] as $channel) {
            $results[$channel] = isset($this->failures[$channel]) ? ['ok' => false, 'error' => $this->failures[$channel]] : ['ok' => true];
        }

        return $results;
    }

    public function failOn(string $channel, string $error): self
    {
        $this->failures[$channel] = $error;

        return $this;
    }

    public function unreachable(string $message = 'n8n ne répond pas.'): self
    {
        $this->unreachable = new N8nException($message);

        return $this;
    }

    public function reachable(): self
    {
        $this->unreachable = null;
        $this->failures = [];

        return $this;
    }

    /**
     * Payloads of one kind.
     *
     * @return list<array<string, mixed>>
     */
    public function ofKind(string $kind): array
    {
        return array_values(array_filter($this->sent, fn (array $payload): bool => $payload['kind'] === $kind));
    }
}
