<?php

namespace App\Http\Controllers\Api;

use App\Enums\RunStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Api\AbortRunRequest;
use App\Http\Requests\Api\FinishRunRequest;
use App\Http\Requests\Api\ShouldRunRequest;
use App\Models\Run;
use App\Notifications\FollowUpReminder;
use App\Notifications\Notifier;
use App\Runs\RunFinisher;
use App\Runs\RunStarter;
use Illuminate\Http\JsonResponse;

/**
 * Start and end of a run, asked by n8n (decisions 0046 and 0047).
 */
final class RunsController extends Controller
{
    /**
     * GET /api/schedule/should-run: run or not; when yes, the run is created.
     */
    public function shouldRun(ShouldRunRequest $request, RunStarter $starter, Notifier $notifier, FollowUpReminder $followUps): JsonResponse
    {
        $decision = $starter->start($request->trigger(), $request->executionId(), $request->retryOf());

        // A run outside the quiet hours sends what waited, and the first one of the day the follow-ups (decision 0063).
        if ($decision->run !== null) {
            $notifier->releaseHeld();
            $followUps->remind();
        }

        return response()->json($decision->toArray());
    }

    /**
     * POST /api/runs/{run}/finish: status, errors and counters of the run.
     */
    public function finish(FinishRunRequest $request, Run $run, RunFinisher $finisher): JsonResponse
    {
        $run = $finisher->finish($run, $request->requestedStatus(), $request->reportedErrors(), $request->stats());
        $next = Run::lastSucceeded();

        return response()->json([
            'run_id' => $run->id,
            'status' => $run->status->value,
            'counts' => $run->counts,
            'errors' => count($run->errors ?? []),
            'since_next' => $next?->started_at?->toIso8601String(),
        ]);
    }

    /**
     * POST /api/runs/abort: the n8n workflow stopped on an error; its run is closed as failed.
     */
    public function abort(AbortRunRequest $request, RunFinisher $finisher): JsonResponse
    {
        $run = $request->namedRun();

        if ($run === null) {
            return response()->json(['run_id' => null, 'reason' => 'Aucun passage en cours pour cette exécution de n8n.']);
        }

        $message = trim((string) $request->input('message')) ?: 'Workflow de n8n arrêté sur une erreur.';
        $run = $finisher->finish($run, RunStatus::Failed, [['context' => 'n8n', 'message' => $message]]);

        return response()->json(['run_id' => $run->id, 'status' => $run->status->value]);
    }
}
