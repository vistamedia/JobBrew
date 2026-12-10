<?php

namespace App\Http\Controllers\Api;

use App\Enums\SourceType;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IngestOffersRequest;
use App\Jobs\ProcessOfferPayload;
use App\Models\OfferPayload;
use App\Models\Source;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stores each offer of a France Travail response byte for byte, answers at
 * once, and leaves the processing to the queue. An offer already received
 * with the same bytes is not stored again (decisions 0037 and 0041).
 */
final class IngestOffersController extends Controller
{
    public function __invoke(IngestOffersRequest $request): JsonResponse
    {
        $source = Source::ofType(SourceType::FranceTravail);
        $run = $request->namedRun();
        $offers = $request->offers();
        $stored = 0;

        foreach ($offers as $json) {
            $payload = OfferPayload::query()->createOrFirst(['payload_hash' => hash('sha256', $json)], [
                'source_id' => $source->id,
                'external_id' => self::externalId($json),
                'payload' => $json,
                'run_id' => $run?->id,
                'received_at' => now(),
            ]);

            if ($payload->wasRecentlyCreated) {
                $stored++;
            }

            // A payload received earlier but not processed yet (worker stopped) is queued again.
            if ($payload->processed_at === null) {
                ProcessOfferPayload::dispatch($payload);
            }
        }

        return response()->json([
            'received' => count($offers),
            'stored' => $stored,
            'already_received' => count($offers) - $stored,
        ], Response::HTTP_ACCEPTED);
    }

    private static function externalId(string $json): ?string
    {
        $id = json_decode($json, true)['id'] ?? null;

        return is_scalar($id) ? (string) $id : null;
    }
}
