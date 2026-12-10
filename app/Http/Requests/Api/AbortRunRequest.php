<?php

namespace App\Http\Requests\Api;

use App\Enums\RunStatus;
use App\Models\Run;

/**
 * POST /api/runs/abort: sent by the n8n error workflow when the run workflow
 * stopped on an error. The run is found by its n8n execution.
 *
 *     {"execution_id": "1234", "message": "Workflow arrêté sur le nœud « Bilan » : ..."}
 */
final class AbortRunRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'execution_id' => ['required', 'string', 'max:32'],
            'message' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function namedRun(): ?Run
    {
        $id = $this->input('execution_id');

        return is_scalar($id) && (string) $id !== ''
            ? Run::query()->where('n8n_execution_id', (string) $id)->where('status', RunStatus::Running)->latest('id')->first()
            : null;
    }
}
