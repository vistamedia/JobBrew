<?php

namespace App\Runs;

use App\Enums\RunStatus;
use App\Models\Run;
use Illuminate\Support\Facades\DB;

/**
 * Closes a run with the report of n8n (POST /api/runs/{run}/finish, decision 0047).
 *
 * - failed: n8n says so, or errors and nothing received at all;
 * - partial: errors (refused page, 429, Gmail unreachable...) but data received;
 * - succeeded: no error. Only a succeeded run moves the start of the next search.
 *
 * Finishing a finished run changes nothing: n8n may send its report twice.
 */
final class RunFinisher
{
    public function __construct(private readonly RunCounts $counts) {}

    /**
     * @param  list<array{context?: string, message?: string}>  $errors
     * @param  array<string, int>  $stats  what n8n counted itself (e-mails read, pages...)
     */
    public function finish(Run $run, ?RunStatus $requested, array $errors = [], array $stats = []): Run
    {
        DB::transaction(function () use ($run, $requested, $errors, $stats): void {
            $locked = Run::query()->lockForUpdate()->findOrFail($run->id);

            if (! $locked->isRunning()) {
                return;
            }

            foreach ($errors as $error) {
                $locked->recordError(trim((string) ($error['context'] ?? 'n8n')) ?: 'n8n', trim((string) ($error['message'] ?? '')) ?: 'Erreur sans message.');
            }

            $locked->refresh();
            $hasErrors = $locked->errors !== null && $locked->errors !== [];

            $status = match (true) {
                $requested === RunStatus::Failed => RunStatus::Failed,
                $hasErrors && ! $this->receivedAnything($locked) => RunStatus::Failed,
                $hasErrors || $requested === RunStatus::Partial => RunStatus::Partial,
                default => RunStatus::Succeeded,
            };

            $locked->update(['status' => $status, 'finished_at' => now()]);

            if ($stats !== []) {
                $locked->updateCounts(fn (array $counts): array => array_merge($counts, ['n8n' => $stats]));
            }
        });

        $run->refresh();
        $this->counts->refresh($run);

        return $run->refresh();
    }

    private function receivedAnything(Run $run): bool
    {
        return ($run->counts['robot']['pages'] ?? 0) > 0
            || $run->payloads()->exists()
            || $run->alertEmails()->exists();
    }
}
