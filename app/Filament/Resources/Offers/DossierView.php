<?php

namespace App\Filament\Resources\Offers;

use App\Dossier\DossierWork;
use App\Dossier\ForbiddenTerms;
use App\Dossier\LetterRules;
use App\Dossier\LetterText;
use App\Enums\AiDriver;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\ResponseDossier;
use App\Models\Setting;

/**
 * What the "Dossier de réponse" tab shows (decision 0071): the dossier chosen
 * in the selector (the latest by default), its letter versions with their
 * number, final text, word count and forbidden terms found (decision 0068),
 * and the dossier work in progress or failed (decision 0067). Needs the
 * relations of OfferFormat::PAGE_RELATIONS.
 */
final class DossierView
{
    /**
     * @return array<string, mixed>
     */
    public static function data(Offer $offer, ?int $selectedId = null): array
    {
        $dossiers = $offer->responseDossiers->sortByDesc('id')->values();
        $dossier = ($selectedId === null ? null : $dossiers->firstWhere('id', $selectedId)) ?? $dossiers->first();
        $terms = ForbiddenTerms::current();
        $rules = LetterRules::current();
        [$days, $reposts] = Setting::recycledThresholds();

        return [
            'offer' => $offer,
            'dossier' => $dossier,
            'dossiers' => $dossiers->mapWithKeys(fn (ResponseDossier $item): array => [$item->id => 'Dossier du '.$item->created_at->format('d/m/Y à H:i')])->all(),
            'letters' => $dossier === null ? [] : self::letters($dossier, $terms, $rules),
            'rules' => $rules,
            'summary' => $dossier === null ? null : self::summary($dossier),
            'canHave' => $offer->canHaveDossier(),
            'running' => DossierWork::isRunning($offer),
            'failed' => $offer->dossier_status?->value === 'failed',
            'task' => DossierWork::describe($offer),
            'since' => isset($offer->dossier_task['requested_at']) ? now()->parse($offer->dossier_task['requested_at'])->format('H:i') : null,
            'error' => $offer->dossier_error,
            'recycled' => $offer->isRecycled($days, $reposts) ? OfferFormat::onlineDays($offer) : null,
            'chosenId' => $offer->application?->letter_version_id,
        ];
    }

    /**
     * Letter versions of the dossier, in the order they were written.
     *
     * @return list<array<string, mixed>>
     */
    private static function letters(ResponseDossier $dossier, ForbiddenTerms $terms, LetterRules $rules): array
    {
        $versions = $dossier->letterVersions->values();
        $numbers = $versions->mapWithKeys(fn (LetterVersion $letter, int $index): array => [$letter->id => $index + 1]);

        return $versions->map(function (LetterVersion $letter) use ($numbers, $terms, $rules, $dossier): array {
            $text = $letter->finalText();
            $words = LetterText::words($text);

            return [
                'model' => $letter,
                'number' => $numbers[$letter->id],
                'text' => $text,
                'words' => $words,
                'lengthOk' => $words >= $rules->minWords && $words <= $rules->maxWords,
                'forbidden' => $terms->find($text),
                'recommended' => $dossier->recommended_letter_version_id === $letter->id,
                'basedOn' => $letter->based_on_id === null ? null : ($numbers[$letter->based_on_id] ?? null),
            ];
        })->all();
    }

    /**
     * When the dossier was prepared, by which driver and model, its tokens and estimated cost.
     */
    private static function summary(ResponseDossier $dossier): string
    {
        $call = $dossier->aiCall;

        return implode(' · ', array_filter([
            'Préparé le '.$dossier->created_at->format('d/m/Y à H:i'),
            $call?->driver->getLabel(),
            $call?->model,
            $call === null ? null : 'prompt '.$call->prompt_version,
            $call?->input_tokens === null ? null : number_format($call->input_tokens + $call->output_tokens + (int) $call->cache_read_tokens + (int) $call->cache_write_tokens, 0, ',', ' ').' jetons',
            $call?->cost_eur === null ? null : number_format((float) $call->cost_eur, 3, ',', ' ').' € estimés'.($call->driver === AiDriver::ClaudeCode ? ' (compris dans l\'abonnement)' : ''),
        ]));
    }
}
