<?php

namespace App\Console\Commands;

use App\Ai\AiAvailability;
use App\Enums\AnalysisStatus;
use App\Ingestion\Alerts\AlertParsers;
use App\Jobs\AnalyzeOffer;
use App\Jobs\ExtractAlertEmail;
use App\Models\AlertEmail;
use App\Models\Offer;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Takes up the AI work left waiting (decision 0058): offers "À analyser" and
 * alert e-mails of an unknown format. They wait when the driver was not
 * configured, when the daily cap or the monthly budget was reached, or when
 * Claude asked to wait. Run every 15 minutes by the scheduler; queues nothing
 * while a limit still holds, so no call is wasted.
 */
#[Signature('ai:process-pending')]
#[Description('Queue the offers waiting for their analysis and the alert e-mails waiting for the AI fallback')]
final class ProcessPendingAiWork extends Command
{
    public function handle(AiAvailability $availability, AlertParsers $parsers): int
    {
        $blocker = $availability->blocker();

        if ($blocker !== null) {
            $this->info('Rien n\'est mis en file : '.$blocker);

            return self::SUCCESS;
        }

        $offers = Offer::query()
            ->where('analysis_status', AnalysisStatus::Pending)
            ->whereNull('archived_at')
            ->orderBy('id')
            ->pluck('id');

        $offers->each(fn (int $id) => AnalyzeOffer::dispatch($id));

        $emails = AlertEmail::query()
            ->whereNull('parsed_at')
            ->orderBy('id')
            ->get(['id', 'sender'])
            ->filter(fn (AlertEmail $email): bool => $parsers->forSender($email->sender) === null);

        $emails->each(fn (AlertEmail $email) => ExtractAlertEmail::dispatch($email->id));

        $this->info(sprintf('%d offre(s) à analyser et %d e-mail(s) au format inconnu mis en file.', $offers->count(), $emails->count()));

        return self::SUCCESS;
    }
}
