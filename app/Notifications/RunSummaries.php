<?php

namespace App\Notifications;

use App\Ai\AiAvailability;
use App\Enums\NotificationKind;
use App\Enums\RunStatus;
use App\Enums\Verdict;
use App\Filament\Resources\Runs\RunResource;
use App\Models\Offer;
use App\Models\OutgoingNotification;
use App\Models\Run;
use App\Runs\RunCounts;
use Illuminate\Support\Collection;

/**
 * Run summary, "sent only if there is news in Oui, Peut-être or À compléter"
 * (specification; decision 0063).
 *
 * The verdicts come from the analyses, made in the queue, often after the end
 * of the run: the summary leaves once the run is finished and all it brought
 * is processed (checked at each refresh of its counters), or 30 minutes after
 * its end when analyses still wait (AI limit, pause), saying so. Decided once
 * per run (runs.summarized_at).
 */
final readonly class RunSummaries
{
    /** Minutes after the end of a run before its summary leaves, analyses finished or not. */
    public const int WAIT_MINUTES = 30;

    /** Verdicts the summary is about, in the order it lists them. */
    private const array VERDICTS = [Verdict::Yes, Verdict::Maybe, Verdict::Incomplete];

    public function __construct(
        private Notifier $notifier,
        private AiAvailability $availability,
    ) {}

    public function consider(Run $run, bool $force = false): ?OutgoingNotification
    {
        if ($run->isRunning() || $run->finished_at === null || $run->summarized_at !== null) {
            return null;
        }

        $waiting = RunCounts::waiting($run);

        if ($waiting > 0 && ! $force && $run->finished_at->isAfter(now()->subMinutes(self::WAIT_MINUTES))) {
            return null;
        }

        // Decided once, even when two workers refresh the counters at the same time.
        if (Run::query()->whereKey($run->id)->whereNull('summarized_at')->update(['summarized_at' => now()]) !== 1) {
            return null;
        }

        $run->summarized_at = now();
        $offers = $this->offers($run);

        if ($offers->isEmpty()) {
            return null;
        }

        return $this->notifier->notify(NotificationKind::RunSummary, 'run_summary:'.$run->id, $this->message($run, $offers, $waiting), runId: $run->id);
    }

    /**
     * Summaries of the runs finished for 30 minutes or more whose analyses still wait.
     *
     * @return int summaries decided
     */
    public function overdue(): int
    {
        $decided = 0;

        Run::query()
            ->whereNull('summarized_at')
            ->whereNotNull('finished_at')
            ->where('status', '!=', RunStatus::Running)
            ->where('finished_at', '<=', now()->subMinutes(self::WAIT_MINUTES))
            ->orderBy('id')
            ->each(function (Run $run) use (&$decided): void {
                $this->consider($run, force: true);
                $decided++;
            });

        return $decided;
    }

    /**
     * New offers of the run in "Oui", "Peut-être" or "À compléter": "Oui" first, then by score.
     *
     * @return Collection<int, Offer>
     */
    public function offers(Run $run): Collection
    {
        $rank = array_flip(array_map(fn (Verdict $verdict): string => $verdict->value, self::VERDICTS));

        return RunCounts::newOffers($run)
            ->whereIn('verdict', self::VERDICTS)
            ->whereNull('archived_at')
            ->get()
            ->sortBy([
                fn (Offer $a, Offer $b): int => $rank[$a->verdict->value] <=> $rank[$b->verdict->value],
                fn (Offer $a, Offer $b): int => ($b->score ?? -1) <=> ($a->score ?? -1),
                fn (Offer $a, Offer $b): int => $a->id <=> $b->id,
            ])
            ->values();
    }

    /**
     * @param  Collection<int, Offer>  $offers
     */
    public function message(Run $run, Collection $offers, int $waiting): Message
    {
        $counts = collect(self::VERDICTS)
            ->map(fn (Verdict $verdict): array => [$verdict, $offers->filter(fn (Offer $offer): bool => $offer->verdict === $verdict)->count()])
            ->filter(fn (array $count): bool => $count[1] > 0)
            ->map(fn (array $count): string => $count[1].' '.$count[0]->getLabel())
            ->implode(', ');

        $errors = count($run->errors ?? []);
        $lines = [sprintf(
            'Passage n° %d (%s), du %s de %s à %s : %s.',
            $run->id,
            mb_strtolower($run->trigger->getLabel()),
            $run->started_at->format('d/m'),
            $run->started_at->format('H:i'),
            $run->finished_at?->format('H:i') ?? '?',
            mb_strtolower($run->status->getLabel()),
        )];

        if ($errors > 0) {
            $lines[] = ($errors === 1 ? '1 erreur' : "{$errors} erreurs").' : voir la fiche du passage dans JobBrew.';
        }

        if ($waiting > 0) {
            $lines[] = ($waiting === 1 ? '1 élément attend' : "{$waiting} éléments attendent").' encore d\'être traité ou analysé : '.($this->availability->blocker() ?? 'analyses en cours.');
        }

        $footer = $offers->contains(fn (Offer $offer): bool => $offer->verdict === Verdict::Incomplete)
            ? ['« À compléter » : extrait d\'une alerte e-mail. Collez le texte complet dans la fiche JobBrew, ou attendez que le robot retrouve l\'offre sur France Travail.']
            : [];

        return new Message(
            title: 'Passage de '.$run->started_at->format('H:i').' : '.$counts,
            lines: $lines,
            items: $offers->map(fn (Offer $offer): MessageItem => new MessageItem(
                title: '['.$offer->verdict->getLabel().'] '.OfferLines::title($offer),
                details: array_values(array_filter([
                    ...OfferLines::details($offer, withCompany: false),
                    $offer->verdict !== Verdict::Incomplete ? $offer->verdict_reason : null,
                ])),
                url: OfferLines::url($offer),
                appUrl: OfferLines::appUrl($offer),
            ))->all(),
            footer: $footer,
            appUrl: RunResource::getUrl('view', ['record' => $run]),
        );
    }
}
