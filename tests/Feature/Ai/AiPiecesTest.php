<?php

use App\Ai\AiAnswer;
use App\Ai\AiPricing;
use App\Ai\AiRequest;
use App\Ai\JsonText;
use App\Analysis\PromptTemplate;
use App\Enums\AiPurpose;
use Illuminate\Support\Facades\File;

/*
 * Pieces of the AI layer without database: cost estimate, reading of a JSON
 * answer, fingerprint of a request, versioned prompts of resources/prompts.
 */

it('estimates the cost from the tokens and the public price of the model', function () {
    $answer = new AiAnswer([], '{}', 'claude-opus-5-5', inputTokens: 2000, outputTokens: 1000, cacheReadTokens: 10_000, cacheWriteTokens: 4000);

    // 2000 × 4 + 1000 × 20 + 10 000 × 0.20 + 4000 × 5 = 50 000 $ per million tokens.
    expect(AiPricing::cost($answer, 'claude-opus-5-5'))->toBe(['usd' => 0.05, 'eur' => round(0.05 * config('jobbrew.ai.usd_to_eur'), 4)]);
});

it('prices an answer of an unknown fallback model at the price of the requested model', function () {
    $answer = new AiAnswer([], '{}', 'claude-opus-4-8', inputTokens: 1_000_000, outputTokens: 0);

    expect(AiPricing::cost($answer, 'claude-sonnet-5-5')['usd'])->toBe(2.0);
});

it('falls back on the cost the driver reported when tokens are missing', function () {
    expect(AiPricing::cost(new AiAnswer([], '{}', 'claude-opus-5-5', reportedCostUsd: 0.12), 'claude-opus-5-5')['usd'])->toBe(0.12);
});

it('reads a JSON object, bare or in fences', function (string $text, ?array $expected) {
    expect(JsonText::decodeObject($text))->toBe($expected);
})->with([
    'bare' => ['{"ok": true}', ['ok' => true]],
    'fenced' => ["Voici :\n```json\n{\"ok\": true}\n```", ['ok' => true]],
    'surrounded' => ['Réponse : {"ok": true} Fin.', ['ok' => true]],
    'list' => ['[1, 2]', null],
    'empty' => ['', null],
    'not json' => ['Je ne peux pas répondre.', null],
]);

it('gives the same fingerprint to the same request, whatever the driver, and a new one when anything changes', function () {
    $request = new AiRequest(AiPurpose::OfferAnalysis, 'Consignes', 'Offre', ['type' => 'object'], 'v1', offerId: 1);
    $other = new AiRequest(AiPurpose::OfferAnalysis, 'Consignes', 'Offre', ['type' => 'object'], 'v1', offerId: 2);

    expect($request->fingerprint('claude-opus-5-5', 'medium'))->toBe($other->fingerprint('claude-opus-5-5', 'medium'))
        ->and($request->fingerprint('claude-opus-5-5', 'high'))->not->toBe($request->fingerprint('claude-opus-5-5', 'medium'))
        ->and($request->fingerprint('claude-sonnet-5-5', 'medium'))->not->toBe($request->fingerprint('claude-opus-5-5', 'medium'))
        ->and((new AiRequest(AiPurpose::OfferAnalysis, 'Consignes', 'Offre', ['type' => 'object'], 'v2'))->fingerprint('claude-opus-5-5', 'medium'))
        ->not->toBe($request->fingerprint('claude-opus-5-5', 'medium'));
});

it('gives every prompt a version and a JSON schema that the API accepts', function () {
    $checkObjects = function (array $schema, string $path) use (&$checkObjects): void {
        if (($schema['type'] ?? null) === 'object') {
            expect($schema['additionalProperties'] ?? null)->toBeFalse("{$path}: additionalProperties must be false")
                ->and(array_keys($schema['properties'] ?? []))->toEqualCanonicalizing($schema['required'] ?? []);
        }

        foreach (['minimum', 'maximum', 'minLength', 'maxLength', 'oneOf', 'not', '$schema'] as $keyword) {
            expect($schema)->not->toHaveKey($keyword);
        }

        foreach ($schema as $key => $value) {
            if (is_array($value)) {
                $checkObjects($value, "{$path}/{$key}");
            }
        }
    };

    foreach (File::glob(resource_path('prompts/*.md')) as $file) {
        $name = basename($file, '.md');
        $template = PromptTemplate::load($name);

        expect($template->version)->toStartWith($name.'-')
            ->and(File::exists(resource_path("prompts/{$name}.schema.json")))->toBeTrue();
        $checkObjects($template->schema, $name);
    }
});
