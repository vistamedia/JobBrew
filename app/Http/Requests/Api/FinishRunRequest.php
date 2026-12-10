<?php

namespace App\Http\Requests\Api;

use App\Enums\RunStatus;
use App\Models\Run;
use Illuminate\Validation\Rule;

/**
 * POST /api/runs/{run}/finish: the report of n8n at the end of a run.
 *
 *     {"status": "partial", "errors": [{"context": "Gmail", "message": "..."}], "stats": {"emails_read": 3}}
 *
 * "status" is optional: Laravel deduces it from the errors (decision 0047).
 */
final class FinishRunRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'status' => ['nullable', Rule::in([RunStatus::Succeeded->value, RunStatus::Partial->value, RunStatus::Failed->value])],
            'errors' => ['nullable', 'array', 'max:500'],
            'errors.*' => ['array'],
            'errors.*.context' => ['nullable', 'string', 'max:255'],
            'errors.*.message' => ['nullable', 'string', 'max:20000'],
            'stats' => ['nullable', 'array', 'max:50'],
            'stats.*' => ['integer', 'min:0'],
        ];
    }

    /**
     * The run of the address: a validation error is attached to it.
     */
    public function namedRun(): ?Run
    {
        $run = $this->route('run');

        return $run instanceof Run ? $run : null;
    }

    public function requestedStatus(): ?RunStatus
    {
        return RunStatus::tryFrom((string) $this->input('status'));
    }

    /**
     * @return list<array{context?: string, message?: string}>
     */
    public function reportedErrors(): array
    {
        return array_values(array_filter((array) $this->input('errors', []), 'is_array'));
    }

    /**
     * @return array<string, int>
     */
    public function stats(): array
    {
        return array_map('intval', (array) $this->input('stats', []));
    }
}
