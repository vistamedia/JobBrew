<?php

namespace App\Filament\Resources\Applications;

use App\Enums\ApplicationStatus;
use App\Filament\Resources\Offers\OfferFormat;
use App\Models\Application;
use App\Models\CvVersion;
use App\Models\Offer;
use App\Tracking\ApplicationRefused;
use App\Tracking\ApplicationTracker;
use App\Tracking\DemarchesExport;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\DateTimePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Actions on an application, shared by the offer page (its "Dossier de
 * réponse" tab), the list and the Kanban board of "Candidatures" (decisions
 * 0069 to 0071). Each one goes through ApplicationTracker. JobBrew never sends
 * anything: "Marquer envoyée" records the date Emmanuel sent it himself.
 *
 * The application is found from the record of the action (an application in
 * the list, an offer on its page) or from the argument "application" (board).
 */
final class ApplicationActions
{
    public static function validate(): Action
    {
        return Action::make('validateApplication')
            ->label('Valider')
            ->icon(Heroicon::OutlinedCheckBadge)
            ->color('success')
            ->visible(fn (?Model $record, array $arguments): bool => self::find($record, $arguments)?->status === ApplicationStatus::ToValidate)
            ->modalHeading('Valider la candidature')
            ->modalDescription(fn (?Model $record, array $arguments): string => self::find($record, $arguments)?->letter_version_id === null
                ? 'Aucune lettre n\'est choisie : vous pouvez valider quand même (candidature sans lettre, formulaire en ligne). Choisissez le CV que vous enverrez.'
                : 'La lettre choisie est copiée dans la candidature. Choisissez le CV que vous enverrez.')
            ->fillForm(fn (?Model $record, array $arguments): array => ['cv_version_id' => self::recommendedCv(self::find($record, $arguments))])
            ->schema([
                Select::make('cv_version_id')
                    ->label('Version du CV')
                    ->options(fn (): array => CvVersion::query()->orderBy('id')->pluck('name', 'id')->all())
                    ->placeholder('Aucune'),
            ])
            ->modalSubmitActionLabel('Valider')
            ->action(function (array $data, ?Model $record, array $arguments): void {
                $application = self::find($record, $arguments, fail: true);

                try {
                    app(ApplicationTracker::class)->validate($application, isset($data['cv_version_id']) ? (int) $data['cv_version_id'] : null);
                } catch (ApplicationRefused $exception) {
                    Notification::make()->title('Validation refusée')->body($exception->getMessage())->danger()->send();

                    return;
                }

                self::refresh($record);
                Notification::make()->title('Candidature validée')->body('Envoyez-la vous-même, puis cliquez sur « Marquer envoyée ».')->success()->send();
            });
    }

    public static function markSent(): Action
    {
        return Action::make('markSent')
            ->label('Marquer envoyée')
            ->icon(Heroicon::OutlinedPaperAirplane)
            ->color('primary')
            ->visible(fn (?Model $record, array $arguments): bool => in_array(self::find($record, $arguments)?->status, [ApplicationStatus::ToValidate, ApplicationStatus::Validated], true) || isset($arguments['application']))
            ->modalHeading('Marquer la candidature envoyée')
            ->modalDescription(fn (): string => 'JobBrew n\'envoie rien : notez la date à laquelle vous avez envoyé vous-même votre candidature. La relance est prévue '.ApplicationTracker::followUpDays().' jours plus tard ; vous pouvez changer cette date.')
            ->fillForm(fn (): array => ['sent_at' => now()->format('Y-m-d H:i'), 'follow_up_at' => ApplicationTracker::followUpDate(now())->toDateString()])
            ->schema(self::sendingFields())
            ->modalSubmitActionLabel('Enregistrer l\'envoi')
            ->action(function (array $data, ?Model $record, array $arguments): void {
                $application = self::find($record, $arguments, fail: true);
                $sentAt = CarbonImmutable::parse($data['sent_at']);

                app(ApplicationTracker::class)->markSent($application, $sentAt, CarbonImmutable::parse($data['follow_up_at']), $data['note'] ?? null);
                self::refresh($record);

                Notification::make()
                    ->title('Candidature envoyée le '.$sentAt->format('d/m/Y'))
                    ->body('Relance prévue le '.CarbonImmutable::parse($data['follow_up_at'])->format('d/m/Y').' : elle arrivera ce matin-là avec les relances du jour.')
                    ->success()
                    ->send();
            });
    }

    public static function changeStatus(): Action
    {
        return Action::make('changeStatus')
            ->label('Changer de statut')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->visible(fn (?Model $record, array $arguments): bool => self::find($record, $arguments) !== null)
            ->modalHeading('Changer le statut de la candidature')
            ->modalDescription('Chaque changement est gardé dans l\'historique avec sa date ; l\'export des démarches les reprend à partir de l\'envoi.')
            ->fillForm(fn (?Model $record, array $arguments): array => [
                'status' => ($arguments['status'] ?? null) ?: self::find($record, $arguments)?->status->value,
                'at' => now()->format('Y-m-d H:i'),
                'follow_up_at' => ApplicationTracker::followUpDate(now())->toDateString(),
            ])
            ->schema([
                Select::make('status')
                    ->label('Statut')
                    ->options(collect(ApplicationStatus::cases())->mapWithKeys(fn (ApplicationStatus $status): array => [$status->value => $status->getLabel()])->all())
                    ->required()
                    ->live(),
                DateTimePicker::make('at')
                    ->label('Date')
                    ->seconds(false)
                    ->required()
                    ->live()
                    ->afterStateUpdated(fn (?string $state, Set $set) => $state === null ? null : $set('follow_up_at', ApplicationTracker::followUpDate(CarbonImmutable::parse($state))->toDateString())),
                DatePicker::make('follow_up_at')
                    ->label('Relance le')
                    ->visible(fn (Get $get): bool => $get('status') === ApplicationStatus::Sent->value)
                    ->required(fn (Get $get): bool => $get('status') === ApplicationStatus::Sent->value),
                Textarea::make('note')->label('Note (facultative)')->rows(2),
            ])
            ->modalSubmitActionLabel('Enregistrer')
            ->action(function (array $data, ?Model $record, array $arguments): void {
                $application = self::find($record, $arguments, fail: true);
                $status = ApplicationStatus::from($data['status']);

                app(ApplicationTracker::class)->changeStatus(
                    $application,
                    $status,
                    CarbonImmutable::parse($data['at']),
                    $data['note'] ?? null,
                    $status === ApplicationStatus::Sent ? CarbonImmutable::parse($data['follow_up_at']) : null,
                );
                self::refresh($record);

                Notification::make()->title('Candidature « '.$status->getLabel().' »')->success()->send();
            });
    }

    public static function notes(): Action
    {
        return Action::make('editNotes')
            ->label('Notes')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->color('gray')
            ->visible(fn (?Model $record, array $arguments): bool => self::find($record, $arguments) !== null)
            ->modalHeading('Notes de la candidature')
            ->fillForm(fn (?Model $record, array $arguments): array => ['notes' => self::find($record, $arguments)?->notes])
            ->schema([Textarea::make('notes')->label('Notes')->rows(6)])
            ->modalSubmitActionLabel('Enregistrer')
            ->action(function (array $data, ?Model $record, array $arguments): void {
                app(ApplicationTracker::class)->saveNotes(self::find($record, $arguments, fail: true), $data['notes'] ?? null);
                self::refresh($record);

                Notification::make()->title('Notes enregistrées')->success()->send();
            });
    }

    /**
     * "Exporter les démarches": the CSV file for France Travail (decision 0070).
     */
    public static function export(): Action
    {
        return Action::make('exportDemarches')
            ->label('Exporter les démarches')
            ->icon(Heroicon::OutlinedArrowDownTray)
            ->color('gray')
            ->modalHeading('Exporter les démarches')
            ->modalDescription('Un fichier CSV, une ligne par démarche faite : envoi, relance, entretien, refus, abandon ; colonnes date, entreprise, poste, lien, source, statut. Il sert de justificatif pour France Travail. Sans dates, tout est exporté.')
            ->schema([
                DatePicker::make('from')->label('Du'),
                DatePicker::make('to')->label('Au'),
            ])
            ->modalSubmitActionLabel('Télécharger')
            ->action(function (array $data): StreamedResponse {
                $export = app(DemarchesExport::class);
                $from = filled($data['from'] ?? null) ? CarbonImmutable::parse($data['from']) : null;
                $to = filled($data['to'] ?? null) ? CarbonImmutable::parse($data['to']) : null;

                return response()->streamDownload(
                    function () use ($export, $from, $to): void {
                        echo $export->csv($from, $to);
                    },
                    DemarchesExport::filename(),
                    ['Content-Type' => 'text/csv; charset=UTF-8'],
                );
            });
    }

    /**
     * Fields of the sending: its date, the follow-up date computed from it, a note.
     *
     * @return list<mixed>
     */
    private static function sendingFields(): array
    {
        return [
            DateTimePicker::make('sent_at')
                ->label('Envoyée le')
                ->seconds(false)
                ->required()
                ->live()
                ->afterStateUpdated(fn (?string $state, Set $set) => $state === null ? null : $set('follow_up_at', ApplicationTracker::followUpDate(CarbonImmutable::parse($state))->toDateString())),
            DatePicker::make('follow_up_at')
                ->label('Relance le')
                ->required(),
            Textarea::make('note')
                ->label('Note (facultative)')
                ->placeholder('Par le formulaire du site, par e-mail au recruteur…')
                ->rows(2),
        ];
    }

    /**
     * The CV version to propose: the one already chosen, or the one the last dossier recommends.
     */
    private static function recommendedCv(?Application $application): ?int
    {
        if ($application === null) {
            return null;
        }

        return $application->cv_version_id ?? $application->offer()->first()?->responseDossiers()->latest('id')->value('recommended_cv_version_id');
    }

    /**
     * @param  array<string, mixed>  $arguments
     */
    private static function find(?Model $record, array $arguments, bool $fail = false): ?Application
    {
        $application = match (true) {
            isset($arguments['application']) => Application::query()->find($arguments['application']),
            $record instanceof Application => $record,
            $record instanceof Offer => $record->relationLoaded('application') ? $record->application : $record->application()->first(),
            default => null,
        };

        if ($application === null && $fail) {
            abort(404);
        }

        return $application;
    }

    private static function refresh(?Model $record): void
    {
        if ($record instanceof Offer) {
            OfferFormat::reload($record);
        } elseif ($record !== null) {
            $record->refresh();
        }
    }
}
