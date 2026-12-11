<?php

namespace App\Runs;

use App\Enums\AnalysisStatus;
use App\Enums\SourceType;
use App\Ingestion\Alerts\AlertParsers;
use App\Models\AlertEmail;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\Run;
use App\Models\Source;
use App\Notifications\RunSummaries;
use Illuminate\Database\Eloquent\Builder;

/**
 * Counters of a run (runs.counts, decision 0047), computed from what the run
 * received, so a replayed request or a retried job never counts twice. The
 * queue processes the data after the run's report: each processed item
 * refreshes the counters of its run.
 *
 *     sources.<source type>: received, new, filtered, duplicates, reposts, out_of_scope, pending
 *     emails: received, processed, pending, unknown_format (waiting for the AI fallback)
 *     verdicts: new offers of the run by verdict (yes, maybe, no, incomplete),
 *               and those waiting for their analysis or whose analysis failed (step 5)
 *     robot: pages, listed, unknown, fetched, skipped, requests (kept by the robot as it reads)
 */
final class RunCounts
{
    /** Counters of one source, in display order. */
    public const array SOURCE_KEYS = ['received', 'new', 'filtered', 'duplicates', 'reposts', 'out_of_scope', 'pending'];

    /** Counters of the verdicts of the new offers, in display order. */
    public const array VERDICT_KEYS = ['yes', 'maybe', 'no', 'incomplete', 'pending', 'failed'];

    public function __construct(
        private readonly AlertParsers $parsers,
        private readonly RunSummaries $summaries,
    ) {}

    public function refresh(Run $run): void
    {
        $sources = [];

        OfferPayload::query()
            ->where('run_id', $run->id)
            ->selectRaw('outcome, processed_at IS NULL AS waiting, COUNT(*) AS total')
            ->groupBy('outcome', 'waiting')
            ->get()
            ->each(function (OfferPayload $row) use (&$sources): void {
                $key = 'france_travail';
                $sources[$key] ??= self::emptySource();

                if ((bool) $row->getAttribute('waiting')) {
                    $sources[$key]['pending'] += (int) $row->getAttribute('total');
                } else {
                    self::add($sources[$key], (string) $row->outcome, (int) $row->getAttribute('total'));
                }
            });

        $emails = ['received' => 0, 'processed' => 0, 'pending' => 0, 'unknown_format' => 0];

        AlertEmail::query()
            ->where('run_id', $run->id)
            ->get(['id', 'sender', 'parser', 'parsed_at', 'outcomes'])
            ->each(function (AlertEmail $email) use (&$sources, &$emails): void {
                $emails['received']++;

                if ($email->parsed_at === null) {
                    $emails[$this->parsers->forSender($email->sender) === null ? 'unknown_format' : 'pending']++;

                    return;
                }

                $emails['processed']++;
                $key = $email->parser === 'ai' ? AlertParsers::sourceTypeFor($email->sender)->value : 'gmail_'.$email->parser;
                $sources[$key] ??= self::emptySource();

                foreach ((array) $email->outcomes as $outcome => $total) {
                    self::add($sources[$key], (string) $outcome, (int) $total);
                }
            });

        ksort($sources);
        $verdicts = $this->verdicts($run);

        $run->updateCounts(fn (array $counts): array => array_merge($counts, ['sources' => $sources, 'emails' => $emails, 'verdicts' => $verdicts]));

        // The summary of a finished run leaves once all it brought is processed (decision 0063).
        $this->summaries->consider($run);
    }

    /**
     * What the run brought that is still being processed: pages and e-mails
     * not read yet, e-mails waiting for the AI fallback, offers waiting for
     * their analysis.
     */
    public static function waiting(Run $run): int
    {
        $counts = $run->counts ?? [];
        $pages = array_sum(array_map(fn (mixed $source): int => (int) ($source['pending'] ?? 0), (array) ($counts['sources'] ?? [])));

        return $pages
            + (int) ($counts['emails']['pending'] ?? 0)
            + (int) ($counts['emails']['unknown_format'] ?? 0)
            + (int) ($counts['verdicts']['pending'] ?? 0);
    }

    /**
     * Refreshes the runs that brought an offer, after its analysis.
     */
    public function refreshForOffer(Offer $offer): void
    {
        $runIds = OfferPayload::query()->where('offer_id', $offer->id)->whereNotNull('run_id')->pluck('run_id')
            ->merge(AlertEmail::query()->whereKey($offer->alert_email_id)->whereNotNull('run_id')->pluck('run_id'))
            ->unique();

        Run::query()->whereKey($runIds)->get()->each(fn (Run $run) => $this->refresh($run));
    }

    /**
     * The offers the run created: from its France Travail pages, and from its alert e-mails.
     *
     * @return Builder<Offer>
     */
    public static function newOffers(Run $run): Builder
    {
        $fromPages = OfferPayload::query()->where('run_id', $run->id)->whereIn('outcome', ['created', 'filtered'])->select('offer_id');
        $emailSources = Source::query()->whereIn('type', array_filter(SourceType::cases(), fn (SourceType $type): bool => str_starts_with($type->value, 'gmail_')))->select('id');
        $fromEmails = AlertEmail::query()->where('run_id', $run->id)->select('id');

        return Offer::query()->where(fn (Builder $query) => $query
            ->whereIn('id', $fromPages)
            ->orWhere(fn (Builder $query) => $query->whereIn('alert_email_id', $fromEmails)->whereIn('source_id', $emailSources)));
    }

    /**
     * Verdicts of the offers the run created.
     *
     * @return array<string, int>
     */
    private function verdicts(Run $run): array
    {
        $verdicts = array_fill_keys(self::VERDICT_KEYS, 0);

        self::newOffers($run)
            ->get(['id', 'verdict', 'analysis_status'])
            ->each(function (Offer $offer) use (&$verdicts): void {
                $key = match (true) {
                    $offer->verdict !== null => $offer->verdict->value,
                    $offer->analysis_status === AnalysisStatus::Failed => 'failed',
                    default => 'pending',
                };
                $verdicts[$key]++;
            });

        return $verdicts;
    }

    /**
     * @return array<string, int>
     */
    public static function emptySource(): array
    {
        return array_fill_keys(self::SOURCE_KEYS, 0);
    }

    /**
     * @param  array<string, int>  $source
     */
    private static function add(array &$source, string $outcome, int $total): void
    {
        // Offers given by the AI fallback but not found in the e-mail were never received (decision 0059).
        if ($outcome === 'rejected') {
            return;
        }

        $source['received'] += $total;

        match ($outcome) {
            'created' => $source['new'] += $total,
            'filtered' => [$source['new'] += $total, $source['filtered'] += $total],
            'duplicate', 'seen_again' => $source['duplicates'] += $total,
            'repost' => [$source['duplicates'] += $total, $source['reposts'] += $total],
            'out_of_scope' => $source['out_of_scope'] += $total,
            default => null,
        };
    }
}
