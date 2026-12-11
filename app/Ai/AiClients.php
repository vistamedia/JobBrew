<?php

namespace App\Ai;

use App\Enums\AiDriver;

/**
 * Gives the client of a driver. The tests put a fake client in place of a
 * driver (fake()), so no test ever reaches Claude.
 */
final class AiClients
{
    /** @var array<string, AiClient> */
    private array $fakes = [];

    public function for(AiDriver $driver): AiClient
    {
        return $this->fakes[$driver->value] ?? match ($driver) {
            AiDriver::ClaudeCode => app(ClaudeCodeClient::class),
            AiDriver::AnthropicApi => app(AnthropicApiClient::class),
        };
    }

    public function fake(AiClient $client): void
    {
        $this->fakes[$client->driver()->value] = $client;
    }
}
