<?php

namespace App\Http\Requests\Api;

use App\Ingestion\FranceTravail\FranceTravailResponse;
use Closure;
use InvalidArgumentException;

/**
 * POST /api/offers/ingest: one France Travail search response, as received.
 *
 *     {"run_id": 12, "response": "<body of the France Travail response, untouched>"}
 *
 * The response travels as a JSON string so that its bytes reach Laravel
 * unchanged (decision 0037). An empty string stands for "no results" (HTTP 204).
 */
final class IngestOffersRequest extends ApiRequest
{
    /** @var list<string>|null */
    private ?array $offers = null;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'run_id' => ['nullable', 'integer'],
            'response' => ['present', 'string', function (string $attribute, mixed $value, Closure $fail): void {
                try {
                    $this->offers = FranceTravailResponse::offers((string) $value);
                } catch (InvalidArgumentException $exception) {
                    $fail($exception->getMessage());
                }
            }],
        ];
    }

    /**
     * The offers of the response, each one byte for byte.
     *
     * @return list<string>
     */
    public function offers(): array
    {
        return $this->offers ?? FranceTravailResponse::offers((string) $this->input('response'));
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'response.present' => 'Le champ « response » (corps de la réponse de France Travail) est obligatoire.',
            'response.string' => 'Le champ « response » doit contenir la réponse de France Travail sous forme de texte.',
        ];
    }
}
