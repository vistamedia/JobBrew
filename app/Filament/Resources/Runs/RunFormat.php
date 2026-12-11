<?php

namespace App\Filament\Resources\Runs;

use App\Enums\SourceType;
use App\Models\Run;

/**
 * French wording of the counters of a run (decision 0047), shared by the list,
 * the run page and the dashboard.
 */
final class RunFormat
{
    /** Counter labels of one source, in display order. */
    public const array SOURCE_COLUMNS = [
        'received' => 'Reçues',
        'new' => 'Nouvelles',
        'filtered' => 'dont filtrées',
        'duplicates' => 'Déjà connues',
        'reposts' => 'dont republiées',
        'out_of_scope' => 'Hors recherche',
        'pending' => 'En attente',
    ];

    /** Counters of the robot, in display order. */
    public const array ROBOT_COLUMNS = [
        'pages' => 'Pages de résultats lues',
        'listed' => 'Offres listées',
        'unknown' => 'Jamais vues avant',
        'fetched' => 'Fiches lues',
        'skipped' => 'Fiches ignorées',
        'requests' => 'Requêtes au site',
    ];

    /** Counters of the alert e-mails, in display order. */
    public const array EMAIL_COLUMNS = [
        'received' => 'E-mails reçus',
        'processed' => 'Lus',
        'pending' => 'En file d\'attente',
        'unknown_format' => 'Format inconnu, en attente du repli IA',
    ];

    /** Verdicts of the new offers of the run (step 5), in display order. */
    public const array VERDICT_COLUMNS = [
        'yes' => 'Oui',
        'maybe' => 'Peut-être',
        'no' => 'Non',
        'incomplete' => 'À compléter',
        'pending' => 'À analyser',
        'failed' => 'Analyse en échec',
    ];

    public static function duration(Run $run): ?string
    {
        if ($run->finished_at === null) {
            return null;
        }

        $seconds = max(0, (int) $run->started_at->diffInSeconds($run->finished_at));

        return $seconds < 60 ? "{$seconds} s" : intdiv($seconds, 60).' min '.str_pad((string) ($seconds % 60), 2, '0', STR_PAD_LEFT).' s';
    }

    public static function sourceLabel(string $key): string
    {
        return SourceType::tryFrom($key)?->getLabel() ?? $key;
    }

    /**
     * Short line for the list, all sources whose key starts with $prefix together: "11 nouvelles sur 167".
     */
    public static function summary(Run $run, string $prefix): ?string
    {
        $totals = ['received' => 0, 'new' => 0];
        $found = false;

        foreach ((array) ($run->counts['sources'] ?? []) as $key => $source) {
            if (! str_starts_with((string) $key, $prefix)) {
                continue;
            }

            $found = true;
            $totals['received'] += (int) ($source['received'] ?? 0);
            $totals['new'] += (int) ($source['new'] ?? 0);
        }

        if (! $found) {
            return null;
        }

        return $totals['new'].' '.($totals['new'] > 1 ? 'nouvelles' : 'nouvelle').' sur '.$totals['received'];
    }

    /**
     * Rows of the "Offres par source" table.
     *
     * @return list<array{label: string, values: array<string, int>}>
     */
    public static function sources(Run $run): array
    {
        $rows = [];

        foreach ((array) ($run->counts['sources'] ?? []) as $key => $source) {
            $values = [];

            foreach (array_keys(self::SOURCE_COLUMNS) as $column) {
                $values[$column] = (int) ($source[$column] ?? 0);
            }

            $rows[] = ['label' => self::sourceLabel((string) $key), 'values' => $values];
        }

        return $rows;
    }

    /**
     * @param  array<string, string>  $columns
     * @return array<string, int>
     */
    public static function counters(Run $run, string $group, array $columns): array
    {
        $values = [];

        foreach ($columns as $key => $label) {
            $values[$label] = (int) ($run->counts[$group][$key] ?? 0);
        }

        return $values;
    }

    public static function n8nUrl(Run $run): ?string
    {
        return $run->n8n_execution_id === null
            ? null
            : rtrim((string) config('jobbrew.n8n.editor_url'), '/').'/workflow/JobBrewPassage01/executions/'.rawurlencode($run->n8n_execution_id);
    }
}
