<?php

namespace App\Ai;

use App\Enums\AiDriver;
use Illuminate\Process\Exceptions\ProcessTimedOutException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Str;

/**
 * Driver "claude_code": the official Claude Code CLI, unmodified, run without
 * interaction with Emmanuel's own subscription token (decisions 0003 and 0054).
 *
 *     claude -p --output-format json --json-schema <schema> --model <model> --effort <effort>
 *            --system-prompt-file <file> --tools "" --strict-mcp-config --disable-slash-commands
 *            --setting-sources "" --no-session-persistence --max-turns 5      (text on stdin)
 *
 * - No built-in tool: the model reads nothing and runs nothing; it only answers.
 * - Run in an empty folder, with no setting source and no MCP server: the CLI
 *   reads nothing of the project (CLAUDE.md, .claude/, .mcp.json).
 * - ANTHROPIC_API_KEY and ANTHROPIC_AUTH_TOKEN are removed from its environment:
 *   in -p mode the CLI would use them before the subscription token.
 * - Nonessential traffic (telemetry, error reports, updates) is turned off.
 * - The answer is the "structured_output" field; failing that, the JSON of the "result" text.
 */
final class ClaudeCodeClient implements AiClient
{
    /** Errors after which Claude asks to wait: the work stays pending (decision 0057). */
    private const array WAIT_ERRORS = ['rate_limit', 'overloaded'];

    public function driver(): AiDriver
    {
        return AiDriver::ClaudeCode;
    }

    public function isConfigured(): bool
    {
        return filled(config('jobbrew.ai.claude_code.oauth_token'));
    }

    public function complete(AiRequest $request, AiSettings $settings): AiAnswer
    {
        $workDir = (string) config('jobbrew.ai.claude_code.work_dir');
        File::ensureDirectoryExists($workDir);

        // The system prompt holds the master profile: a file avoids a very long argument, and is deleted at once.
        $systemFile = $workDir.'/system-'.Str::random(16).'.md';
        File::put($systemFile, $request->system);

        try {
            $result = Process::path($workDir)
                ->timeout((int) config('jobbrew.ai.timeout'))
                ->env($this->environment())
                ->input($request->prompt)
                ->run($this->command($request, $settings, $systemFile));
        } catch (ProcessTimedOutException $exception) {
            throw new AiCallFailed('La CLI Claude Code n\'a pas répondu dans le délai de '.config('jobbrew.ai.timeout').' secondes.', previous: $exception);
        } finally {
            File::delete($systemFile);
        }

        $output = trim($result->output());
        $json = json_decode($output, true);

        if (! is_array($json)) {
            $message = trim($result->errorOutput()) ?: $output;

            throw new AiCallFailed('La CLI Claude Code a répondu sans JSON (code '.$result->exitCode().') : '.Str::limit($message, 500), $output !== '' ? $output : null);
        }

        if (($json['is_error'] ?? false) === true || ! $result->successful()) {
            $this->fail($json, $output);
        }

        $data = is_array($json['structured_output'] ?? null) && ! array_is_list($json['structured_output'])
            ? $json['structured_output']
            : JsonText::decodeObject(is_string($json['result'] ?? null) ? $json['result'] : null);

        if ($data === null) {
            throw new AiCallFailed('La réponse de Claude ne contient pas l\'objet JSON attendu ('.($json['subtype'] ?? 'sans détail').').', $output);
        }

        $usage = is_array($json['usage'] ?? null) ? $json['usage'] : [];
        $models = is_array($json['modelUsage'] ?? null) ? array_keys($json['modelUsage']) : [];

        return new AiAnswer(
            data: $data,
            raw: json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            model: is_string($models[0] ?? null) ? $models[0] : $settings->model,
            inputTokens: self::integer($usage['input_tokens'] ?? null),
            outputTokens: self::integer($usage['output_tokens'] ?? null),
            cacheReadTokens: self::integer($usage['cache_read_input_tokens'] ?? null),
            cacheWriteTokens: self::integer($usage['cache_creation_input_tokens'] ?? null),
            reportedCostUsd: is_numeric($json['total_cost_usd'] ?? null) ? (float) $json['total_cost_usd'] : null,
        );
    }

    /**
     * @return list<string>
     */
    public function command(AiRequest $request, AiSettings $settings, string $systemFile): array
    {
        return [
            (string) config('jobbrew.ai.claude_code.binary'),
            '-p',
            '--output-format', 'json',
            '--json-schema', json_encode($request->schema, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
            '--model', $settings->model,
            '--effort', $settings->effort,
            '--system-prompt-file', $systemFile,
            '--tools', '',
            '--strict-mcp-config',
            '--disable-slash-commands',
            '--setting-sources', '',
            '--no-session-persistence',
            // The structured answer goes through a tool call of the CLI, re-asked when it misses the schema.
            '--max-turns', '5',
        ];
    }

    /**
     * @return array<string, string|false>
     */
    public function environment(): array
    {
        return [
            'CLAUDE_CODE_OAUTH_TOKEN' => (string) config('jobbrew.ai.claude_code.oauth_token'),
            // false removes the variable: in -p mode the CLI would use them before the subscription token.
            'ANTHROPIC_API_KEY' => false,
            'ANTHROPIC_AUTH_TOKEN' => false,
            'CLAUDE_CODE_DISABLE_NONESSENTIAL_TRAFFIC' => '1',
            'CLAUDE_CODE_SKIP_PROMPT_HISTORY' => '1',
            'DISABLE_AUTOUPDATER' => '1',
        ];
    }

    /**
     * @param  array<string, mixed>  $json
     */
    private function fail(array $json, string $output): never
    {
        $error = is_string($json['api_error'] ?? null) ? $json['api_error'] : null;
        $message = is_string($json['result'] ?? null) && $json['result'] !== '' ? $json['result'] : ($error ?? 'erreur sans détail');

        if (in_array($error, self::WAIT_ERRORS, true) || preg_match('/usage limit|limit reached|rate limit|overloaded/i', $message) === 1) {
            throw new AiUnavailable(AiUnavailable::RATE_LIMITED, 'Claude demande d\'attendre : '.Str::limit($message, 300));
        }

        if ($error === 'no_credential' || $error === 'authentication_failed') {
            throw new AiCallFailed('Le jeton de l\'abonnement Claude est absent, expiré ou révoqué ('.$message.'). Générez-en un nouveau avec « claude setup-token ».', $output);
        }

        throw new AiCallFailed('La CLI Claude Code a échoué : '.Str::limit($message, 500), $output);
    }

    private static function integer(mixed $value): ?int
    {
        return is_numeric($value) ? (int) $value : null;
    }
}
