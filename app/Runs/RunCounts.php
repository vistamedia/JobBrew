<?php

namespace App\Runs;

use App\Ingestion\Alerts\AlertParsers;
use App\Models\AlertEmail;
use App\Models\OfferPayload;
use App\Models\Run;

/**
 * Counters of a run (runs.counts, decision 0047), computed from what the run
 * received, so a replayed request or a retried job never counts twice. The
 * queue processes the data after the run's report: each processed item
 * refreshes the counters of its run.
 *
 *     sources.<source type>: received, new, filtered, duplicates, reposts, out_of_scope, pending
 *     emails: received, processed, pending, unknown_format
 *     robot: pages, listed, unknown, fetched, skipped, requests (kept by the robot as it reads)
 */
final class RunCounts
{
    /** Counters of one source, in display order. */
    public const array SOURCE_KEYS = ['received', 'new', 'filtered', 'duplicates', 'reposts', 'out_of_scope', 'pending'];

    public function __construct(private readonly AlertParsers $parsers) {}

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
                $key = 'gmail_'.$email->parser;
                $sources[$key] ??= self::emptySource();

                foreach ((array) $email->outcomes as $outcome => $total) {
                    self::add($sources[$key], (string) $outcome, (int) $total);
                }
            });

        ksort($sources);

        $run->updateCounts(fn (array $counts): array => array_merge($counts, ['sources' => $sources, 'emails' => $emails]));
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
