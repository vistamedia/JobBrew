<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\RobotResponseRequest;
use App\Http\Requests\Api\SearchQueriesRequest;
use App\Models\SearchQuery;
use App\Robot\FranceTravailRobot;
use Illuminate\Http\JsonResponse;
use InvalidArgumentException;
use Symfony\Component\HttpFoundation\Response;

/**
 * The France Travail searches and the pages read by the robot (decision 0045).
 */
final class RobotController extends Controller
{
    /**
     * GET /api/search-queries: the active searches, and, for a running run,
     * the first page n8n must read for each of them.
     */
    public function searchQueries(SearchQueriesRequest $request, FranceTravailRobot $robot): JsonResponse
    {
        $run = $request->namedRun();
        $searches = SearchQuery::query()->where('active', true)->orderBy('id')->get();

        return response()->json([
            'run_id' => $run?->id,
            'since' => $run?->since?->toIso8601String(),
            'searches' => $searches->map(fn (SearchQuery $query): array => [
                'id' => $query->id,
                'label' => $query->label(),
                'location' => $query->location,
                'location_code' => $query->location_code,
                'radius_km' => $query->radius_km,
                'domain' => $query->domain,
                'contracts' => $query->contracts,
                'keywords' => $query->keywords,
                'title_words' => $query->title_words,
            ])->all(),
            'requests' => $run !== null && $run->isRunning() ? $robot->firstRequests($run) : [],
        ]);
    }

    /**
     * POST /api/france-travail/responses: keeps what was read, answers with the next requests.
     */
    public function response(RobotResponseRequest $request, FranceTravailRobot $robot): JsonResponse
    {
        $run = $request->namedRun();

        if ($run === null || ! $run->isRunning()) {
            return response()->json(['requests' => [], 'reason' => 'Passage déjà clos : rien de plus à lire.']);
        }

        try {
            $next = $robot->handle($run, (array) $request->input('request'), $request->status(), (string) $request->input('body', ''), $request->error());
        } catch (InvalidArgumentException $exception) {
            $run->recordError('robot France Travail', $exception->getMessage());

            return response()->json(['message' => $exception->getMessage(), 'requests' => []], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        return response()->json(['requests' => $next]);
    }
}
