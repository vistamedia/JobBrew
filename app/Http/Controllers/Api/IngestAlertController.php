<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\IngestAlertRequest;
use App\Jobs\ProcessAlertEmail;
use App\Models\AlertEmail;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stores an alert e-mail in full, answers at once, and leaves the extraction
 * of its offers to the queue. The Gmail identifier makes the call idempotent:
 * an e-mail received again is not stored twice (decision 0041).
 */
final class IngestAlertController extends Controller
{
    public function __invoke(IngestAlertRequest $request): JsonResponse
    {
        $data = $request->validated();

        $email = AlertEmail::query()->createOrFirst(['message_id' => $data['message_id']], [
            'run_id' => $request->namedRun()?->id,
            'sender' => $data['sender'],
            'subject' => $data['subject'] ?? null,
            'received_at' => isset($data['received_at']) ? Carbon::parse($data['received_at'])->setTimezone(config('app.timezone')) : now(),
            'headers' => $data['headers'] ?? null,
            'body_html' => $data['html'] ?? null,
            'body_text' => $data['text'] ?? null,
        ]);

        $stored = $email->wasRecentlyCreated;

        if ($email->parsed_at === null) {
            ProcessAlertEmail::dispatch($email);
        }

        return response()->json([
            'alert_email_id' => $email->id,
            'stored' => $stored,
            'already_received' => ! $stored,
        ], $stored ? Response::HTTP_ACCEPTED : Response::HTTP_OK);
    }
}
