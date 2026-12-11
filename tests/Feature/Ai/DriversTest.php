<?php

use App\Ai\AiCallFailed;
use App\Ai\AiClients;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Ai\AnthropicApiClient;
use App\Ai\ClaudeCodeClient;
use App\Analysis\OfferAnalyzer;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Models\AiCall;
use App\Models\Setting;
use GuzzleHttp\Psr7\Response;
use Illuminate\Process\PendingProcess;
use Illuminate\Support\Facades\Process;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Tests\Support\AnalysisFixtures;

/*
 * The two real drivers, without network (decisions 0054 and 0055): the CLI is
 * a fake process, the API a fake HTTP transport. The acceptance criterion of
 * step 5: the same analysis goes through both drivers.
 */

/**
 * JSON printed by "claude -p --output-format json --json-schema", as read with the CLI 2.1.341.
 *
 * @param  array<string, mixed>  $overrides
 */
function claudeCodeOutput(array $overrides = []): string
{
    return json_encode([
        'type' => 'result',
        'subtype' => 'success',
        'is_error' => false,
        'duration_ms' => 41_250,
        'num_turns' => 2,
        'result' => '',
        'structured_output' => AnalysisFixtures::answer(),
        'total_cost_usd' => 0.051,
        'usage' => ['input_tokens' => 3200, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2800, 'output_tokens' => 1650],
        'modelUsage' => ['claude-opus-5-5' => ['inputTokens' => 3200, 'outputTokens' => 1650]],
        ...$overrides,
    ], JSON_UNESCAPED_UNICODE);
}

/**
 * A Messages API answer whose text is the JSON of the analysis.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function apiMessage(array $overrides = []): array
{
    return [
        'id' => 'msg_demo_0001',
        'type' => 'message',
        'role' => 'assistant',
        'model' => 'claude-opus-5-5',
        'content' => [['type' => 'text', 'text' => json_encode(AnalysisFixtures::answer(), JSON_UNESCAPED_UNICODE)]],
        'stop_reason' => 'end_turn',
        'stop_sequence' => null,
        'usage' => ['input_tokens' => 3200, 'output_tokens' => 1650, 'cache_creation_input_tokens' => 0, 'cache_read_input_tokens' => 2800],
        ...$overrides,
    ];
}

/**
 * A PSR-18 client that answers the given responses in order and keeps the requests.
 */
function fakeTransport(ResponseInterface ...$responses): ClientInterface
{
    return new class($responses) implements ClientInterface
    {
        /** @var list<RequestInterface> */
        public array $requests = [];

        /** @param list<ResponseInterface> $responses */
        public function __construct(private array $responses) {}

        public function sendRequest(RequestInterface $request): ResponseInterface
        {
            $this->requests[] = $request;

            return array_shift($this->responses) ?? throw new RuntimeException('No more fake responses.');
        }
    };
}

function jsonResponse(array $body, int $status = 200): Response
{
    return new Response($status, ['content-type' => 'application/json', 'request-id' => 'req_demo'], json_encode($body, JSON_UNESCAPED_UNICODE));
}

function realAiClients(?ClientInterface $transport = null): void
{
    app()->instance(AiClients::class, new AiClients);
    app()->instance(AnthropicApiClient::class, new AnthropicApiClient($transport));
}

function demoRequest(): AiRequest
{
    return new AiRequest(AiPurpose::ConnectionCheck, 'Consignes et profil.', 'Texte à lire.', ['type' => 'object', 'additionalProperties' => false, 'required' => ['ok'], 'properties' => ['ok' => ['type' => 'boolean']]], 'test-1');
}

function demoSettings(AiDriver $driver = AiDriver::ClaudeCode): AiSettings
{
    return new AiSettings($driver, 'claude-opus-5-5', 'medium', 20.0, 40);
}

beforeEach(function () {
    Process::preventStrayProcesses();
});

describe('claude_code', function () {
    beforeEach(function () {
        config(['jobbrew.ai.claude_code.oauth_token' => 'demo-oauth-token']);
    });

    it('runs the official CLI without tools, project settings or MCP, with the subscription token only', function () {
        Process::fake(['*' => Process::result(output: claudeCodeOutput(['structured_output' => ['ok' => true]]))]);

        $answer = app(ClaudeCodeClient::class)->complete(demoRequest(), demoSettings());

        expect($answer->data)->toBe(['ok' => true])
            ->and($answer->model)->toBe('claude-opus-5-5')
            ->and($answer->inputTokens)->toBe(3200)
            ->and($answer->cacheReadTokens)->toBe(2800)
            ->and($answer->reportedCostUsd)->toBe(0.051);

        Process::assertRan(function (PendingProcess $process): bool {
            $command = $process->command;
            $flag = fn (string $name): ?string => ($index = array_search($name, $command, true)) === false ? null : $command[$index + 1];

            expect($command[0])->toBe('claude')
                ->and($command[1])->toBe('-p')
                ->and($flag('--output-format'))->toBe('json')
                ->and(json_decode($flag('--json-schema'), true))->toBe(demoRequest()->schema)
                ->and($flag('--model'))->toBe('claude-opus-5-5')
                ->and($flag('--effort'))->toBe('medium')
                ->and($flag('--tools'))->toBe('')
                ->and($flag('--setting-sources'))->toBe('')
                ->and($command)->toContain('--strict-mcp-config', '--disable-slash-commands', '--no-session-persistence')
                ->and($process->input)->toBe('Texte à lire.')
                ->and($process->path)->toBe(config('jobbrew.ai.claude_code.work_dir'))
                ->and($process->environment['CLAUDE_CODE_OAUTH_TOKEN'])->toBe('demo-oauth-token')
                // In -p mode the CLI would use an API key before the subscription token: it is removed.
                ->and($process->environment['ANTHROPIC_API_KEY'])->toBeFalse()
                ->and($process->environment['ANTHROPIC_AUTH_TOKEN'])->toBeFalse()
                ->and($process->environment['CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC'])->toBe('1');

            // The system prompt goes through a file, deleted after the call.
            expect(file_exists($flag('--system-prompt-file')))->toBeFalse();

            return true;
        });
    });

    it('reads the JSON of the result text when the structured output is missing', function () {
        Process::fake(['*' => Process::result(output: claudeCodeOutput(['structured_output' => null, 'result' => "Voici :\n```json\n{\"ok\": true}\n```"]))]);

        expect(app(ClaudeCodeClient::class)->complete(demoRequest(), demoSettings())->data)->toBe(['ok' => true]);
    });

    it('explains a missing or revoked token', function () {
        Process::fake(['*' => Process::result(output: claudeCodeOutput(['is_error' => true, 'api_error' => 'no_credential', 'result' => 'Not logged in · Please run /login', 'structured_output' => null]), exitCode: 1)]);

        expect(fn () => app(ClaudeCodeClient::class)->complete(demoRequest(), demoSettings()))
            ->toThrow(AiCallFailed::class, 'claude setup-token');
    });

    it('waits when the subscription reached its usage limit', function () {
        Process::fake(['*' => Process::result(output: claudeCodeOutput(['is_error' => true, 'api_error' => 'rate_limit', 'result' => 'Claude AI usage limit reached', 'structured_output' => null]), exitCode: 1)]);

        expect(fn () => app(ClaudeCodeClient::class)->complete(demoRequest(), demoSettings()))
            ->toThrow(AiUnavailable::class, 'Claude demande d\'attendre');
    });

    it('fails on an output that is not JSON', function () {
        Process::fake(['*' => Process::result(output: '', errorOutput: 'claude: command not found', exitCode: 127)]);

        expect(fn () => app(ClaudeCodeClient::class)->complete(demoRequest(), demoSettings()))
            ->toThrow(AiCallFailed::class, 'command not found');
    });

    it('is not configured without the token', function () {
        config(['jobbrew.ai.claude_code.oauth_token' => '']);

        expect(app(ClaudeCodeClient::class)->isConfigured())->toBeFalse();
    });
});

describe('anthropic_api', function () {
    beforeEach(function () {
        config(['jobbrew.ai.anthropic_api.key' => 'demo-api-key']);
    });

    it('calls the Messages API with structured output, prompt caching and the server-side fallback', function () {
        $transport = fakeTransport(jsonResponse(apiMessage(['content' => [['type' => 'text', 'text' => '{"ok":true}']]])));

        $answer = (new AnthropicApiClient($transport))->complete(demoRequest(), demoSettings(AiDriver::AnthropicApi));

        expect($answer->data)->toBe(['ok' => true])
            ->and($answer->inputTokens)->toBe(3200)
            ->and($answer->outputTokens)->toBe(1650)
            ->and($answer->cacheReadTokens)->toBe(2800);

        $request = $transport->requests[0];
        $body = json_decode((string) $request->getBody(), true);

        expect((string) $request->getUri())->toBe('https://api.anthropic.com/v1/messages')
            ->and($request->getHeaderLine('Authorization'))->toBe('Bearer demo-api-key')
            ->and($request->getHeaderLine('anthropic-beta'))->toContain(AnthropicApiClient::FALLBACK_BETA)
            ->and($body['model'])->toBe('claude-opus-5-5')
            ->and($body['system'])->toBe('Consignes et profil.')
            ->and($body['messages'])->toBe([['role' => 'user', 'content' => 'Texte à lire.']])
            ->and($body['output_config'])->toEqual(['effort' => 'medium', 'format' => ['type' => 'json_schema', 'schema' => demoRequest()->schema]])
            ->and($body['cache_control'])->toBe(['type' => 'ephemeral'])
            ->and($body['fallbacks'])->toBe('default')
            ->and($body)->not->toHaveKey('thinking');
    });

    it('fails on a refusal, with its category', function () {
        $transport = fakeTransport(jsonResponse(apiMessage([
            'content' => [],
            'stop_reason' => 'refusal',
            'stop_details' => ['type' => 'refusal', 'category' => 'cyber', 'explanation' => null],
        ])));

        expect(fn () => (new AnthropicApiClient($transport))->complete(demoRequest(), demoSettings(AiDriver::AnthropicApi)))
            ->toThrow(AiCallFailed::class, 'catégorie cyber');
    });

    it('fails when the answer is cut by the token limit', function () {
        $transport = fakeTransport(jsonResponse(apiMessage(['stop_reason' => 'max_tokens', 'content' => [['type' => 'text', 'text' => '{"ok":']]])));

        expect(fn () => (new AnthropicApiClient($transport))->complete(demoRequest(), demoSettings(AiDriver::AnthropicApi)))
            ->toThrow(AiCallFailed::class, 'Réponse coupée');
    });

    it('waits on a rate limit or an overload', function (int $status, string $type) {
        $transport = fakeTransport(jsonResponse(['type' => 'error', 'error' => ['type' => $type, 'message' => 'Slow down']], $status));

        expect(fn () => (new AnthropicApiClient($transport))->complete(demoRequest(), demoSettings(AiDriver::AnthropicApi)))
            ->toThrow(AiUnavailable::class);
    })->with([[429, 'rate_limit_error'], [529, 'overloaded_error']]);

    it('fails on a refused key', function () {
        $transport = fakeTransport(jsonResponse(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']], 401));

        expect(fn () => (new AnthropicApiClient($transport))->complete(demoRequest(), demoSettings(AiDriver::AnthropicApi)))
            ->toThrow(AiCallFailed::class, 'clé d\'API Anthropic est refusée');
    });
});

it('gives the same analysis through both drivers', function () {
    AnalysisFixtures::profile();
    config([
        'jobbrew.ai.claude_code.oauth_token' => 'demo-oauth-token',
        'jobbrew.ai.anthropic_api.key' => 'demo-api-key',
    ]);
    Process::fake(['*' => Process::result(output: claudeCodeOutput())]);
    $transport = fakeTransport(jsonResponse(apiMessage()));
    realAiClients($transport);

    Setting::put(Setting::AI_DRIVER, AiDriver::ClaudeCode->value);
    $byCli = app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer(['external_id' => 'DEMO8001']))->fresh();

    Setting::put(Setting::AI_DRIVER, AiDriver::AnthropicApi->value);
    $byApi = app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer(['external_id' => 'DEMO8002']), force: true)->fresh();

    expect($byApi->analysis)->toEqual($byCli->analysis)
        ->and($byApi->verdict)->toBe($byCli->verdict)
        ->and($byApi->score)->toBe($byCli->score)
        ->and(AiCall::orderBy('id')->pluck('driver')->all())->toBe([AiDriver::ClaudeCode, AiDriver::AnthropicApi]);

    // The same request was sent to both: same instructions, profile and offer text.
    $cliPrompt = null;
    Process::assertRan(function (PendingProcess $process) use (&$cliPrompt): bool {
        $cliPrompt = $process->input;

        return true;
    });
    $apiBody = json_decode((string) $transport->requests[0]->getBody(), true);

    expect(str_replace('DEMO8001', 'DEMO8002', (string) $cliPrompt))->toBe($apiBody['messages'][0]['content'])
        ->and($apiBody['system'])->toContain('[S2] Laravel — niveau expert');
});
