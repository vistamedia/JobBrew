<?php

namespace App\Tracking;

use App\Enums\ApplicationStatus;
use App\Models\ApplicationEvent;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

/**
 * CSV export of the démarches, the proof of job search for France Travail
 * (specification; decision 0070): one line per step taken on a sent
 * application (sending, follow-up, interview, rejection, withdrawal), oldest
 * first, with the columns of the specification: date, company, position,
 * link, source, status. UTF-8 with BOM, semicolons and CRLF, so Excel in
 * French opens it with its accents and columns.
 */
final class DemarchesExport
{
    /** Statuses that are steps taken; "À valider" and "Validée" are preparation. */
    public const array STEPS = [
        ApplicationStatus::Sent,
        ApplicationStatus::FollowedUp,
        ApplicationStatus::Interview,
        ApplicationStatus::Rejected,
        ApplicationStatus::Abandoned,
    ];

    public const array HEADER = ['Date', 'Entreprise', 'Poste', 'Lien', 'Source', 'Statut'];

    /**
     * @return Collection<int, ApplicationEvent>
     */
    public function events(?CarbonInterface $from = null, ?CarbonInterface $to = null): Collection
    {
        return ApplicationEvent::query()
            ->with('application.offer.source')
            ->whereIn('status', self::STEPS)
            ->whereHas('application', fn ($query) => $query->whereNotNull('sent_at'))
            ->when($from !== null, fn ($query) => $query->where('occurred_at', '>=', $from->copy()->startOfDay()))
            ->when($to !== null, fn ($query) => $query->where('occurred_at', '<=', $to->copy()->endOfDay()))
            ->orderBy('occurred_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return list<list<string>>
     */
    public function rows(?CarbonInterface $from = null, ?CarbonInterface $to = null): array
    {
        return $this->events($from, $to)->map(function (ApplicationEvent $event): array {
            $offer = $event->application->offer;

            return [
                $event->occurred_at->format('d/m/Y'),
                (string) ($offer->company ?? ''),
                $offer->title,
                (string) ($offer->url ?? ''),
                $offer->source->name,
                $event->status->getLabel(),
            ];
        })->values()->all();
    }

    public function csv(?CarbonInterface $from = null, ?CarbonInterface $to = null): string
    {
        $stream = fopen('php://temp', 'r+');
        fwrite($stream, "\u{FEFF}");

        foreach ([self::HEADER, ...$this->rows($from, $to)] as $row) {
            fputcsv($stream, $row, ';', '"', '', "\r\n");
        }

        rewind($stream);
        $csv = (string) stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    public static function filename(?CarbonInterface $now = null): string
    {
        return 'demarches-'.($now ?? now())->format('Y-m-d').'.csv';
    }
}
