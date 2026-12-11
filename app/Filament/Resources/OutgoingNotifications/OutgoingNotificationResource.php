<?php

namespace App\Filament\Resources\OutgoingNotifications;

use App\Enums\NotificationChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Filament\Actions\NotificationActions;
use App\Filament\Resources\Offers\OfferResource;
use App\Filament\Resources\OutgoingNotifications\Pages\ListOutgoingNotifications;
use App\Filament\Resources\OutgoingNotifications\Pages\ViewOutgoingNotification;
use App\Filament\Resources\Runs\RunResource;
use App\Models\OutgoingNotification;
use App\Notifications\MessageRenderer;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Notification log (decision 0064): every notification sent to Emmanuel,
 * its text, and what each channel answered. Read only; "Envoyer maintenant"
 * and "Renvoyer" act on one notification.
 */
class OutgoingNotificationResource extends Resource
{
    protected static ?string $model = OutgoingNotification::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBellAlert;

    protected static string|UnitEnum|null $navigationGroup = 'Veille';

    protected static ?int $navigationSort = 4;

    protected static ?string $navigationLabel = 'Notifications';

    protected static ?string $modelLabel = 'notification';

    protected static ?string $pluralModelLabel = 'notifications';

    protected static ?string $breadcrumb = 'Notifications';

    protected static ?string $slug = 'notifications';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->poll('10s')
            ->recordUrl(fn (OutgoingNotification $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('created_at')
                    ->label('Créée')
                    ->dateTime('d/m/Y à H:i')
                    ->sortable(),
                TextColumn::make('kind')
                    ->label('Type')
                    ->badge(),
                TextColumn::make('title')
                    ->label('Titre')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('channels')
                    ->label('Canaux')
                    ->state(fn (OutgoingNotification $record): string => NotificationChannel::labels($record->channelList())),
                TextColumn::make('status')
                    ->label('Statut')
                    ->badge()
                    ->tooltip(fn (OutgoingNotification $record): ?string => $record->error),
                TextColumn::make('sent_at')
                    ->label('Envoyée')
                    ->dateTime('d/m à H:i')
                    ->placeholder('—'),
            ])
            ->filters([
                SelectFilter::make('kind')
                    ->label('Type')
                    ->options(NotificationKind::class),
                SelectFilter::make('status')
                    ->label('Statut')
                    ->options(NotificationStatus::class),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
                NotificationActions::sendNow(),
                NotificationActions::resend(),
            ]);
    }

    public static function infolist(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make()
                    ->columns(4)
                    ->schema([
                        TextEntry::make('status')->label('Statut')->badge(),
                        TextEntry::make('kind')->label('Type')->badge(),
                        TextEntry::make('created_at')->label('Créée')->dateTime('d/m/Y à H:i:s'),
                        TextEntry::make('sent_at')->label('Envoyée')->dateTime('d/m/Y à H:i:s')->placeholder('—'),
                        TextEntry::make('channels')
                            ->label('Canaux')
                            ->state(fn (OutgoingNotification $record): string => NotificationChannel::labels($record->channelList())),
                        TextEntry::make('attempts')->label('Appels à n8n'),
                        TextEntry::make('offer_id')
                            ->label('Offre')
                            ->formatStateUsing(fn (OutgoingNotification $record): string => (string) $record->offer?->title)
                            ->url(fn (OutgoingNotification $record): ?string => $record->offer_id === null ? null : OfferResource::getUrl('view', ['record' => $record->offer_id]))
                            ->color('primary')
                            ->placeholder('—'),
                        TextEntry::make('run_id')
                            ->label('Passage')
                            ->formatStateUsing(fn (int $state): string => "n° {$state}")
                            ->url(fn (OutgoingNotification $record): ?string => $record->run_id === null ? null : RunResource::getUrl('view', ['record' => $record->run_id]))
                            ->color('primary')
                            ->placeholder('—'),
                    ]),
                Section::make('Réponse de chaque canal')
                    ->description('Ce que n8n a répondu au dernier envoi. Un canal sans réglage (adresse, conversation Telegram, sujet ntfy) échoue sans être essayé.')
                    ->visible(fn (OutgoingNotification $record): bool => ($record->results ?? []) !== [] || filled($record->error))
                    ->schema([
                        TextEntry::make('results')
                            ->hiddenLabel()
                            ->state(fn (OutgoingNotification $record): array => $record->resultLines())
                            ->listWithLineBreaks()
                            ->placeholder('Aucune réponse de n8n.'),
                        TextEntry::make('error')
                            ->label('Erreur')
                            ->visible(fn (OutgoingNotification $record): bool => filled($record->error) && ($record->results ?? []) === []),
                    ]),
                Section::make('Message')
                    ->description('Tel qu\'il part par e-mail. Sur Telegram et ntfy, le même texte, sans les liens vers JobBrew, qui ne s\'ouvrent que sur l\'ordinateur.')
                    ->schema([
                        ViewEntry::make('message_text')
                            ->hiddenLabel()
                            ->state(fn (OutgoingNotification $record): string => app(MessageRenderer::class)->text($record->toMessage()))
                            ->view('filament.as-received'),
                    ]),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListOutgoingNotifications::route('/'),
            'view' => ViewOutgoingNotification::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
