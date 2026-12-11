<?php

namespace Tests\Support;

use App\Ai\AiAnswer;
use App\Ai\AiClient;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Enums\AiDriver;
use RuntimeException;
use Throwable;

/**
 * Fake AI driver of the tests (specification: "les tests utilisent un faux
 * client, sans réseau"). It answers, in order, the objects or exceptions it
 * was given, and keeps every request it received.
 */
final class FakeAiClient implements AiClient
{
    /** @var list<AiRequest> */
    public array $requests = [];

    /**
     * @param  list<array<string, mixed>|Throwable>  $answers
     */
    public function __construct(
        private readonly AiDriver $driver = AiDriver::ClaudeCode,
        private array $answers = [],
        private readonly bool $configured = true,
    ) {}

    public static function unconfigured(AiDriver $driver): self
    {
        return new self($driver, configured: false);
    }

    public function driver(): AiDriver
    {
        return $this->driver;
    }

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function complete(AiRequest $request, AiSettings $settings): AiAnswer
    {
        $this->requests[] = $request;
        $next = array_shift($this->answers) ?? throw new RuntimeException('Le faux client d\'IA n\'a plus de réponse préparée.');

        if ($next instanceof Throwable) {
            throw $next;
        }

        return new AiAnswer(
            data: $next,
            raw: json_encode($next, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            model: $settings->model,
            inputTokens: 4000,
            outputTokens: 1500,
            cacheReadTokens: 0,
            cacheWriteTokens: 0,
        );
    }
}
