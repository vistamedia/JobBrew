<?php

namespace App\Http\Requests\Api;

use App\Enums\RunTrigger;
use App\Models\Run;
use Illuminate\Validation\Rule;

/**
 * GET /api/schedule/should-run: asked by n8n every 30 minutes (trigger
 * "scheduled"), and by its run-now webhook (trigger "manual" or "catch_up").
 *
 *     ?trigger=manual&execution_id=1234&retry_of=12
 */
final class ShouldRunRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'trigger' => ['nullable', Rule::enum(RunTrigger::class)],
            'execution_id' => ['nullable', 'string', 'max:32'],
            'retry_of' => ['nullable', 'integer', Rule::exists('runs', 'id')],
        ];
    }

    public function trigger(): RunTrigger
    {
        return RunTrigger::tryFrom((string) $this->query('trigger')) ?? RunTrigger::Scheduled;
    }

    public function retryOf(): ?Run
    {
        $id = $this->query('retry_of');

        return is_numeric($id) ? Run::query()->find((int) $id) : null;
    }

    public function executionId(): ?string
    {
        $id = $this->query('execution_id');

        return is_scalar($id) && (string) $id !== '' ? (string) $id : null;
    }
}
