<?php

namespace App\Filament\Resources\Offers;

use App\Enums\AiDriver;
use App\Enums\AnalysisStatus;
use App\Enums\Verdict;
use App\Models\Offer;

/**
 * Display of offer values shared by the list and the offer page.
 */
final class OfferFormat
{
    /** Relations shown on the offer page, nested ones included (strict mode, decision 0035). */
    public const array PAGE_RELATIONS = [
        'source', 'alertEmail', 'texts', 'sightings.source', 'analysisCall',
        'application.events', 'application.cvVersion', 'application.letterVersion',
        'responseDossiers.letterVersions', 'responseDossiers.recommendedCvVersion', 'responseDossiers.aiCall',
    ];

    /**
     * Yearly gross range in thousands of euros ("45 – 52 k€"), or the salary text.
     */
    public static function salary(Offer $offer): ?string
    {
        $min = $offer->salary_min;
        $max = $offer->salary_max;

        if ($min === null && $max === null) {
            return $offer->salary_text;
        }

        $k = fn (int $amount): string => rtrim(rtrim(number_format($amount / 1000, 1, ',', ' '), '0'), ',');

        return match (true) {
            $min !== null && $max !== null && $min !== $max => $k($min).' – '.$k($max).' k€',
            $max === null => 'dès '.$k((int) $min).' k€',
            $min === null => 'jusqu\'à '.$k($max).' k€',
            default => $k($max).' k€',
        };
    }

    /**
     * What the verdict badge shows: the verdict, or "Analyse en échec" for a
     * full offer whose analysis failed; null ("À analyser") while it waits.
     */
    public static function verdictBadge(Offer $offer): Verdict|AnalysisStatus|null
    {
        return $offer->verdict ?? ($offer->analysis_status === AnalysisStatus::Failed ? AnalysisStatus::Failed : null);
    }

    /**
     * One line on the analysis: when, by which driver and model, its tokens and estimated cost.
     * Needs the "analysisCall" relation loaded.
     */
    public static function analysisSummary(Offer $offer): ?string
    {
        $call = $offer->analysisCall;

        if ($offer->analyzed_at === null || $call === null) {
            return null;
        }

        $tokens = $call->input_tokens !== null && $call->output_tokens !== null
            ? number_format($call->input_tokens + $call->output_tokens + (int) $call->cache_read_tokens + (int) $call->cache_write_tokens, 0, ',', ' ').' jetons'
            : null;
        $cost = $call->cost_eur !== null ? number_format((float) $call->cost_eur, 3, ',', ' ').' € estimés'.($call->driver === AiDriver::ClaudeCode ? ' (compris dans l\'abonnement)' : '') : null;

        return implode(' · ', array_filter([
            'Analysée le '.$offer->analyzed_at->format('d/m/Y à H:i'),
            $call->driver->getLabel(),
            $call->model,
            'prompt '.$call->prompt_version,
            $tokens,
            $cost,
        ]));
    }

    /**
     * Reloads an offer after an action of its page: refresh() reloads the
     * relations already loaded, not the nested ones, which strict mode would
     * then refuse to load lazily (decision 0035).
     */
    public static function reload(Offer $offer): void
    {
        $offer->refresh();
        $offer->load(self::PAGE_RELATIONS);
    }

    public static function onlineDays(Offer $offer): ?string
    {
        $days = $offer->onlineDays();

        return match (true) {
            $days === null => null,
            $days === 0 => 'aujourd\'hui',
            $days === 1 => '1 jour',
            default => $days.' jours',
        };
    }
}
