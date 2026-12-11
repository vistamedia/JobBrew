<?php

namespace App\Filament\Resources\Applications;

use App\Enums\ApplicationStatus;
use App\Filament\Resources\Applications\Pages\ApplicationsBoard;
use App\Filament\Resources\Applications\Pages\ListApplications;
use App\Filament\Resources\Offers\OfferResource;
use App\Models\Application;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Candidatures" (specification; decision 0071): the follow-up of every
 * application, as a list and as a Kanban board, right under the dashboard.
 * A line opens the "Dossier de réponse" tab of its offer. Applications are
 * created by the analysis ("Oui", "Peut-être") or by a letter chosen; they are
 * never created nor deleted here.
 */
class ApplicationResource extends Resource
{
    protected static ?string $model = Application::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedClipboardDocumentCheck;

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Candidatures';

    protected static ?string $modelLabel = 'candidature';

    protected static ?string $pluralModelLabel = 'candidatures';

    protected static ?string $breadcrumb = 'Candidatures';

    protected static ?string $slug = 'candidatures';

    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Applications waiting for a decision, and the follow-ups due.
     */
    public static function getNavigationBadge(): ?string
    {
        $due = Application::query()
            ->where('status', ApplicationStatus::Sent)
            ->whereDate('follow_up_at', '<=', now()->toDateString())
            ->count();

        return $due > 0 ? (string) $due : null;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'danger';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Relances dues';
    }

    public static function dossierUrl(Application $application): string
    {
        return OfferResource::getUrl('view', ['record' => $application->offer_id, 'onglet' => 'dossier']);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with(['offer.source', 'letterVersion', 'cvVersion']))
            ->defaultSort('updated_at', 'desc')
            ->recordUrl(fn (Application $record): string => static::dossierUrl($record))
            ->columns([
                TextColumn::make('offer.title')
                    ->label('Offre')
                    ->weight('medium')
                    ->wrap()
                    ->description(fn (Application $record): string => implode(' · ', array_filter([$record->offer->company, $record->offer->location])))
                    ->searchable(['title', 'company']),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->sortable(),
                TextColumn::make('offer.verdict')
                    ->label('Verdict')
                    ->badge(),
                TextColumn::make('letterVersion.angle')
                    ->label('Lettre choisie')
                    ->wrap()
                    ->placeholder('—'),
                TextColumn::make('cvVersion.name')
                    ->label('CV')
                    ->placeholder('—'),
                TextColumn::make('sent_at')
                    ->label('Envoyée le')
                    ->date('d/m/Y')
                    ->sortable()
                    ->placeholder('—'),
                TextColumn::make('follow_up_at')
                    ->label('Relance le')
                    ->date('d/m/Y')
                    ->sortable()
                    ->color(fn (Application $record): ?string => $record->isFollowUpDue() ? 'danger' : null)
                    ->description(fn (Application $record): ?string => $record->isFollowUpDue() ? 'Relance due' : null)
                    ->placeholder('—'),
                TextColumn::make('notes')
                    ->label('Notes')
                    ->limit(60)
                    ->wrap()
                    ->toggleable()
                    ->placeholder('—'),
                TextColumn::make('updated_at')
                    ->label('Mise à jour')
                    ->since()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Statut')
                    ->multiple()
                    ->options(collect(ApplicationStatus::cases())->mapWithKeys(fn (ApplicationStatus $status): array => [$status->value => $status->getLabel()])->all()),
                Filter::make('follow_up_due')
                    ->label('Relance due')
                    ->toggle()
                    ->query(fn (Builder $query) => $query
                        ->where('status', ApplicationStatus::Sent)
                        ->whereDate('follow_up_at', '<=', now()->toDateString())),
            ])
            ->recordActions([
                ApplicationActions::markSent(),
                ApplicationActions::changeStatus(),
                ApplicationActions::notes(),
                Action::make('openDossier')
                    ->label('Dossier')
                    ->icon(Heroicon::OutlinedDocumentText)
                    ->color('gray')
                    ->url(fn (Application $record): string => static::dossierUrl($record)),
            ])
            ->emptyStateHeading('Aucune candidature')
            ->emptyStateDescription('Les offres « Oui » et « Peut-être » entrent ici au statut « À valider » dès leur analyse.');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListApplications::route('/'),
            'board' => ApplicationsBoard::route('/tableau'),
        ];
    }
}
