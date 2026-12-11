<?php

namespace App\Ai;

use Anthropic\Beta\Messages\BetaMessage;
use Anthropic\Client;
use Anthropic\Core\Exceptions\APIConnectionException;
use Anthropic\Core\Exceptions\APIException;
use Anthropic\Core\Exceptions\AuthenticationException;
use Anthropic\Core\Exceptions\OverloadedException;
use Anthropic\Core\Exceptions\PermissionDeniedException;
use Anthropic\Core\Exceptions\RateLimitException;
use App\Enums\AiDriver;
use GuzzleHttp\Client as GuzzleClient;
use Illuminate\Support\Str;
use Psr\Http\Client\ClientInterface;

/**
 * Driver "anthropic_api": the Messages API through the official PHP SDK, with
 * an API key billed per use (decision 0055).
 *
 * - Structured output: the answer follows the JSON schema of the request.
 * - Automatic prompt caching: the instructions and the master profile, the same
 *   for every offer, cost a tenth or less after the first call.
 * - Server-side fallback ("default"): if the model declines for policy
 *   reasons, the API runs the same request on the model Anthropic sets as its
 *   fallback; a model without fallback answers alone.
 * - No "thinking" parameter: current models think adaptively, steered by effort.
 */
final class AnthropicApiClient implements AiClient
{
    public const string FALLBACK_BETA = 'server-side-fallback-2026-07-01';

    /**
     * @param  ClientInterface|null  $transporter  HTTP client given by the tests; the SDK finds Guzzle otherwise.
     */
    public function __construct(private readonly ?ClientInterface $transporter = null) {}

    public function driver(): AiDriver
    {
        return AiDriver::AnthropicApi;
    }

    public function isConfigured(): bool
    {
        return filled(config('jobbrew.ai.anthropic_api.key'));
    }

    public function complete(AiRequest $request, AiSettings $settings): AiAnswer
    {
        try {
            $message = $this->client()->beta->messages->create(
                maxTokens: (int) config('jobbrew.ai.max_tokens'),
                messages: [['role' => 'user', 'content' => $request->prompt]],
                model: $settings->model,
                cacheControl: ['type' => 'ephemeral'],
                fallbacks: 'default',
                outputConfig: [
                    'effort' => $settings->effort,
                    'format' => ['type' => 'json_schema', 'schema' => $request->schema],
                ],
                system: $request->system,
                betas: [self::FALLBACK_BETA],
            );
        } catch (RateLimitException|OverloadedException $exception) {
            throw new AiUnavailable(AiUnavailable::RATE_LIMITED, 'L\'API Anthropic demande d\'attendre : '.Str::limit($exception->getMessage(), 300));
        } catch (AuthenticationException|PermissionDeniedException $exception) {
            throw new AiCallFailed('La clé d\'API Anthropic est refusée : '.Str::limit($exception->getMessage(), 300), previous: $exception);
        } catch (APIConnectionException $exception) {
            throw new AiCallFailed('L\'API Anthropic est injoignable ou n\'a pas répondu à temps : '.Str::limit($exception->getMessage(), 300), previous: $exception);
        } catch (APIException $exception) {
            throw new AiCallFailed('L\'API Anthropic a refusé la requête : '.Str::limit($exception->getMessage(), 500), previous: $exception);
        }

        return $this->answer($message, $settings);
    }

    private function answer(BetaMessage $message, AiSettings $settings): AiAnswer
    {
        $text = '';

        foreach ($message->content as $block) {
            if ($block->type === 'text') {
                $text .= $block->text;
            }
        }

        if ($message->stopReason === 'refusal') {
            $category = $message->stopDetails?->category;

            throw new AiCallFailed('Claude a refusé de répondre'.(is_string($category) ? ' (catégorie '.$category.')' : '').'.', $text !== '' ? $text : null);
        }

        if ($message->stopReason === 'max_tokens') {
            throw new AiCallFailed('Réponse coupée : la limite de '.config('jobbrew.ai.max_tokens').' jetons de sortie est atteinte.', $text !== '' ? $text : null);
        }

        $data = JsonText::decodeObject($text);

        if ($data === null) {
            throw new AiCallFailed('La réponse de Claude ne contient pas l\'objet JSON attendu.', $text !== '' ? $text : null);
        }

        return new AiAnswer(
            data: $data,
            raw: $text,
            model: $message->model !== '' ? $message->model : $settings->model,
            inputTokens: $message->usage->inputTokens,
            outputTokens: $message->usage->outputTokens,
            cacheReadTokens: $message->usage->cacheReadInputTokens,
            cacheWriteTokens: $message->usage->cacheCreationInputTokens,
        );
    }

    private function client(): Client
    {
        // The SDK does not apply a "timeout" option of its own: the delay is set on the HTTP client (decision 0072).
        $options = $this->transporter !== null
            ? ['transporter' => $this->transporter, 'maxRetries' => 0]
            : ['transporter' => new GuzzleClient(['timeout' => (float) config('jobbrew.ai.timeout')]), 'maxRetries' => 2];

        // The key of the settings only: never a profile or a token found elsewhere on the machine.
        return new Client(apiKey: (string) config('jobbrew.ai.anthropic_api.key'), requestOptions: $options);
    }
}
