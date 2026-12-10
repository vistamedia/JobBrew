<?php

namespace App\Filament\Widgets;

use App\Filament\Actions\RunNowAction;
use App\Filament\Resources\Runs\RunFormat;
use App\Filament\Resources\Runs\RunResource;
use App\Models\Run;
use App\Runs\RunSchedule;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Widgets\Widget;

/**
 * Dashboard: the last run (time, status, new offers) and the next planned one,
 * with "Lancer un passage" (specification, "Tableau de bord").
 */
class LastRunWidget extends Widget implements HasActions, HasSchemas
{
    use InteractsWithActions;
    use InteractsWithSchemas;

    protected string $view = 'filament.widgets.last-run';

    protected static ?int $sort = 1;

    protected int|string|array $columnSpan = 'full';

    protected ?string $pollingInterval = '15s';

    public function runNowAction(): Action
    {
        return RunNowAction::make();
    }

    /**
     * @return array<string, mixed>
     */
    protected function getViewData(): array
    {
        $run = Run::query()->latest('started_at')->latest('id')->first();
        $next = RunSchedule::fromSettings()->nextSlot(now());

        return [
            'run' => $run,
            'url' => $run === null ? null : RunResource::getUrl('view', ['record' => $run]),
            'listUrl' => RunResource::getUrl(),
            'franceTravail' => $run === null ? null : RunFormat::summary($run, 'france_travail'),
            'alerts' => $run === null ? null : RunFormat::summary($run, 'gmail_'),
            'errors' => $run === null ? 0 : count($run->errors ?? []),
            'next' => $next?->translatedFormat('l j F à H:i'),
        ];
    }
}
