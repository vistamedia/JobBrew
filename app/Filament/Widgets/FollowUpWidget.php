<?php

namespace App\Filament\Widgets;

use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\Verdict;
use App\Filament\Resources\Applications\ApplicationResource;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\Application;
use App\Models\Offer;
use App\Notifications\FollowUpReminder;
use Filament\Widgets\Widget;

/**
 * Dashboard, under the last run (specification, "Tableau de bord"; decision
 * 0071): new offers since yesterday by verdict, applications by status, and
 * the follow-ups due. Each number opens the filtered list.
 */
class FollowUpWidget extends Widget
{
    protected string $view = 'filament.widgets.follow-up';

    protected static ?int $sort = 2;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '60s';

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $since = now()->subDay()->startOfDay();
        $new = Offer::query()->whereNull('archived_at')->where('first_seen_at', '>=', $since);
        $verdicts = (clone $new)->whereNotNull('verdict')->selectRaw('verdict, COUNT(*) AS total')->groupBy('verdict')->pluck('total', 'verdict');
        $statuses = Application::query()->selectRaw('status, COUNT(*) AS total')->groupBy('status')->pluck('total', 'status');
        $offersUrl = OfferResource::getUrl();

        $offers = collect([Verdict::Yes, Verdict::Maybe, Verdict::Incomplete, Verdict::No])->map(fn (Verdict $verdict): array => [
            'label' => $verdict->getLabel(),
            'color' => $verdict->getColor(),
            'count' => (int) ($verdicts[$verdict->value] ?? 0),
            'url' => $offersUrl.'?'.http_build_query(['filters' => ['verdict' => ['values' => [$verdict->value]]]]),
        ])->push([
            'label' => AnalysisStatus::Pending->getLabel(),
            'color' => 'gray',
            'count' => (clone $new)->whereNull('verdict')->where('analysis_status', AnalysisStatus::Pending)->count(),
            'url' => $offersUrl.'?'.http_build_query(['filters' => ['verdict' => ['values' => ['pending']]]]),
        ])->all();

        return [
            'since' => $since,
            'offers' => $offers,
            'applications' => collect(ApplicationStatus::cases())->map(fn (ApplicationStatus $status): array => [
                'label' => $status->getLabel(),
                'color' => $status->getColor(),
                'count' => (int) ($statuses[$status->value] ?? 0),
                'url' => ApplicationResource::getUrl().'?'.http_build_query(['filters' => ['status' => ['values' => [$status->value]]]]),
            ])->all(),
            'due' => app(FollowUpReminder::class)->due(),
            'applicationsUrl' => ApplicationResource::getUrl(),
        ];
    }
}
