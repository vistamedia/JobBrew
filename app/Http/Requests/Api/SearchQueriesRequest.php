<?php

namespace App\Http\Requests\Api;

/**
 * GET /api/search-queries?run_id=12: the France Travail searches of a run.
 */
final class SearchQueriesRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'run_id' => ['nullable', 'integer'],
        ];
    }
}
