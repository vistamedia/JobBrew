<?php

namespace App\Ai;

use App\Enums\AiPurpose;

/**
 * What is sent to the model, whatever the driver: instructions and master
 * profile (system), the text to work on (prompt), and the JSON schema the
 * answer must follow. The same request gives the same fingerprint, so an
 * identical request is answered once (decision 0057).
 */
final readonly class AiRequest
{
    /**
     * @param  array<string, mixed>  $schema  JSON Schema of the answer.
     */
    public function __construct(
        public AiPurpose $purpose,
        public string $system,
        public string $prompt,
        public array $schema,
        public string $promptVersion,
        public ?int $offerId = null,
        public ?int $alertEmailId = null,
    ) {}

    /**
     * SHA-256 of everything that shapes the answer: task, model, effort,
     * prompt version, instructions, text and schema; not the driver, so the
     * same analysis is not paid twice after a change of driver.
     */
    public function fingerprint(string $model, string $effort): string
    {
        return hash('sha256', json_encode([
            $this->purpose->value,
            $model,
            $effort,
            $this->promptVersion,
            $this->system,
            $this->prompt,
            $this->schema,
        ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
    }
}
