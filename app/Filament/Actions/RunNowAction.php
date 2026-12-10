<?php

namespace App\Filament\Actions;

use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Models\Run;
use App\N8n\N8nClient;
use App\N8n\N8nException;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;

/**
 * "Lancer un passage" and "Relancer": ask the run-now webhook of n8n for a run
 * at once (decision 0048). n8n answers as soon as Laravel has created the run,
 * then reads the sources; the "Passages" screen follows its progress.
 */
final class RunNowAction
{
    public static function make(string $name = 'runNow'): Action
    {
        return Action::make($name)
            ->label('Lancer un passage')
            ->icon(Heroicon::OutlinedPlay)
            ->action(fn () => self::launch());
    }

    /**
     * Row action of a failed or partial run: a new manual run, linked to it,
     * that searches again from the last successful run.
     */
    public static function retry(): Action
    {
        return Action::make('retry')
            ->label('Relancer')
            ->icon(Heroicon::OutlinedArrowPath)
            ->visible(fn (Run $record): bool => in_array($record->status, [RunStatus::Failed, RunStatus::Partial], true))
            ->action(fn (Run $record) => self::launch($record));
    }

    private static function launch(?Run $retryOf = null): void
    {
        try {
            $result = app(N8nClient::class)->runNow(RunTrigger::Manual, $retryOf);
        } catch (N8nException $exception) {
            Notification::make()
                ->title('Passage non lancé')
                ->body($exception->getMessage())
                ->danger()
                ->persistent()
                ->send();

            return;
        }

        if ($result->started) {
            Notification::make()
                ->title("Passage n° {$result->runId} lancé")
                ->body('n8n lit France Travail et Gmail ; le journal des passages se met à jour tout seul.')
                ->success()
                ->send();

            return;
        }

        Notification::make()
            ->title('Pas de nouveau passage')
            ->body($result->reason)
            ->warning()
            ->send();
    }
}
