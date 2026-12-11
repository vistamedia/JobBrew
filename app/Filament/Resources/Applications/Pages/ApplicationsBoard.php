<?php

namespace App\Filament\Resources\Applications\Pages;

use App\Enums\ApplicationStatus;
use App\Filament\Resources\Applications\ApplicationActions;
use App\Filament\Resources\Applications\ApplicationResource;
use App\Models\Application;
use App\Tracking\ApplicationTracker;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Support\Enums\Width;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;

/**
 * "Candidatures", as a Kanban board (decision 0071): one column per status,
 * cards dragged from one column to another. Moving a card to "Envoyée" opens
 * the dates of the sending; any other move is recorded at once, dated now.
 */
class ApplicationsBoard extends Page
{
    protected static string $resource = ApplicationResource::class;

    protected string $view = 'filament.applications.board';

    protected static ?string $title = 'Candidatures';

    protected static ?string $breadcrumb = 'Tableau';

    /** Seven columns: the whole width of the screen. */
    protected Width|string|null $maxContentWidth = Width::Full;

    public function getSubheading(): string
    {
        return 'Glissez une carte d\'une colonne à l\'autre pour changer son statut ; vers « Envoyée », JobBrew demande la date d\'envoi. Une carte ouvre le dossier de réponse de l\'offre.';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('list')
                ->label('Liste')
                ->icon(Heroicon::OutlinedListBullet)
                ->color('gray')
                ->url(ApplicationResource::getUrl()),
            ApplicationActions::export(),
        ];
    }

    public function markSentAction(): Action
    {
        return ApplicationActions::markSent();
    }

    public function changeStatusAction(): Action
    {
        return ApplicationActions::changeStatus();
    }

    /**
     * A card dropped on a column, or moved with its menu.
     */
    public function moveApplication(int $id, string $status): void
    {
        $application = Application::query()->findOrFail($id);
        $target = ApplicationStatus::tryFrom($status);

        if ($target === null || $application->status === $target) {
            return;
        }

        if ($target === ApplicationStatus::Sent) {
            $this->mountAction('markSent', ['application' => $application->id]);

            return;
        }

        app(ApplicationTracker::class)->changeStatus($application, $target);

        Notification::make()->title('Candidature « '.$target->getLabel().' »')->body($application->offer()->value('title'))->success()->send();
    }

    /**
     * @return array<string, array{status: ApplicationStatus, applications: Collection<int, Application>}>
     */
    public function columns(): array
    {
        $applications = Application::query()->with('offer')->orderByDesc('updated_at')->orderByDesc('id')->get()->groupBy(fn (Application $application): string => $application->status->value);

        return collect(ApplicationStatus::cases())->mapWithKeys(fn (ApplicationStatus $status): array => [
            $status->value => ['status' => $status, 'applications' => $applications->get($status->value, collect())],
        ])->all();
    }
}
