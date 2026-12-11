<?php

namespace App\Jobs;

use App\Ai\AiCallFailed;
use App\Ai\AiUnavailable;
use App\Analysis\AlertEmailExtractor;
use App\Analysis\AnalysisInvalid;
use App\Models\AlertEmail;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Str;
use Throwable;

/**
 * AI fallback for an alert e-mail of a platform without parser (decision
 * 0059), on the "ai" queue. When nothing can be sent, the e-mail stays waiting
 * and "ai:process-pending" takes it up again later; an error is kept on the
 * e-mail, shown in "E-mails d'alerte".
 */
final class ExtractAlertEmail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300];

    public int $uniqueFor = 3600;

    /** Seconds before the worker stops the job: two calls to Claude at most, plus a margin. */
    public int $timeout;

    public function __construct(public int $alertEmailId)
    {
        $this->onQueue('ai');
        $this->timeout = (int) config('jobbrew.ai.timeout') * 2 + 60;
    }

    public function uniqueId(): string
    {
        return (string) $this->alertEmailId;
    }

    public function handle(AlertEmailExtractor $extractor): void
    {
        $email = AlertEmail::query()->find($this->alertEmailId);

        if ($email === null || $email->parsed_at !== null) {
            return;
        }

        try {
            $extractor->extract($email);
        } catch (AiUnavailable) {
            // Waits: the reason is shown on the offer list and in "Paramètres"; ai:process-pending takes it up again.
            return;
        } catch (AnalysisInvalid $exception) {
            $this->recordError($email, $exception->getMessage());
        } catch (AiCallFailed $exception) {
            $email->update(['error' => 'Essai '.$this->attempts().' sur '.$this->tries.' : '.$exception->getMessage()]);

            throw $exception;
        }
    }

    public function failed(Throwable $exception): void
    {
        $email = AlertEmail::query()->find($this->alertEmailId);

        if ($email !== null && $email->parsed_at === null) {
            $this->recordError($email, $exception->getMessage());
        }
    }

    private function recordError(AlertEmail $email, string $message): void
    {
        $email->update(['error' => Str::limit('Repli IA en échec : '.$message, 2000)]);
        $email->loadMissing('run')->run?->recordError('e-mail d\'alerte '.$email->message_id, 'Repli IA en échec : '.Str::limit($message, 500));
    }
}
