<?php

namespace App\Http\Requests\Api;

use App\Robot\FranceTravailRobot;
use Illuminate\Validation\Rule;

/**
 * POST /api/france-travail/responses: what n8n read for a request of the robot (decision 0045).
 *
 *     {"run_id": 12, "request": {<request as given>}, "status": 200, "body": "<page or JSON, untouched>", "error": null}
 *
 * "status" is empty and "error" filled when n8n got no answer at all.
 */
final class RobotResponseRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'run_id' => ['required', 'integer', Rule::exists('runs', 'id')],
            'request' => ['required', 'array'],
            'request.kind' => ['required', Rule::in([FranceTravailRobot::LISTING, FranceTravailRobot::OFFER])],
            'status' => ['nullable', 'integer', 'between:100,599'],
            'body' => ['nullable', 'string'],
            'error' => ['nullable', 'string', 'max:20000'],
        ];
    }

    public function status(): ?int
    {
        $status = $this->input('status');

        return is_numeric($status) ? (int) $status : null;
    }

    public function error(): ?string
    {
        $error = $this->input('error');

        return is_string($error) && trim($error) !== '' ? trim($error) : null;
    }
}
