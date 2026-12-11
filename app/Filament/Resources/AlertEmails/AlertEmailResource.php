<?php

namespace App\Filament\Resources\AlertEmails;

use App\Analysis\AlertEmailExtractor;
use App\Filament\Resources\AlertEmails\Pages\ListAlertEmails;
use App\Filament\Resources\AlertEmails\Pages\ViewAlertEmail;
use App\Models\AlertEmail;
use App\Models\Offer;
use BackedEnum;
use Filament\Actions\ViewAction;
use Filament\Infolists\Components\RepeatableEntry;
use Filament\Infolists\Components\TextEntry;
use Filament\Infolists\Components\ViewEntry;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Alert e-mails received from Gmail, read only and kept in full. The bodies
 * are shown as text, never rendered as HTML: no tracking pixel is loaded and
 * no link is opened (decision 0043).
 */
class AlertEmailResource extends Resource
{
    protected static ?string $model = AlertEmail::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedEnvelope;

    protected static string|UnitEnum|null $navigationGroup = 'Veille';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'E-mails d\'alerte';

    protected static ?string $modelLabel = 'e-mail d\'alerte';

    protected static ?string $pluralModelLabel = 'e-mails d\'alerte';

    protected static ?string $breadcrumb = 'E-mails d\'alerte';

    protected static ?string $slug = 'e-mails-d-alerte';

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('received_at', 'desc')
            ->recordUrl(fn (AlertEmail $record): string => static::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('received_at')
                    ->label('Reçu le')
                    ->dateTime('d/m/Y à H:i')
                    ->sortable(),
                TextColumn::make('sender')
                    ->label('Expéditeur')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('subject')
                    ->label('Objet')
                    ->wrap()
                    ->searchable(),
                TextColumn::make('status')
                    ->label('Lecture')
                    ->state(fn (AlertEmail $record): string => self::status($record))
                    ->badge()
                    ->color(fn (AlertEmail $record): string => match (true) {
                        $record->error !== null => 'danger',
                        $record->parsed_at === null => 'warning',
                        default => 'success',
                    }),
                TextColumn::make('offers_found')
                    ->label('Offres')
                    ->numeric()
                    ->placeholder('—'),
            ])
            ->recordActions([
                ViewAction::make()->label('Ouvrir'),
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
                        TextEntry::make('sender')->label('Expéditeur'),
                        TextEntry::make('received_at')->label('Reçu le')->dateTime('d/m/Y à H:i'),
                        TextEntry::make('status')
                            ->label('Lecture')
                            ->state(fn (AlertEmail $record): string => self::status($record))
                            ->badge(),
                        TextEntry::make('offers_found')->label('Offres extraites')->placeholder('—'),
                        TextEntry::make('rejected')
                            ->label('Offres données par l\'IA mais introuvables dans l\'e-mail, écartées')
                            ->state(fn (AlertEmail $record): int => (int) ($record->outcomes['rejected'] ?? 0))
                            ->visible(fn (AlertEmail $record): bool => (int) ($record->outcomes['rejected'] ?? 0) > 0)
                            ->columnSpanFull(),
                        TextEntry::make('error')->label('Erreur')->color('danger')->columnSpanFull()->visible(fn (AlertEmail $record): bool => $record->error !== null),
                    ]),
                Section::make(fn (AlertEmail $record): string => 'Offres extraites ('.$record->offers->count().')')
                    ->visible(fn (AlertEmail $record): bool => $record->offers->isNotEmpty())
                    ->schema([
                        RepeatableEntry::make('offers')
                            ->hiddenLabel()
                            ->columns(3)
                            ->schema([
                                TextEntry::make('title')
                                    ->label('Intitulé')
                                    ->url(fn (Offer $record): string => route('filament.admin.resources.offres.view', $record))
                                    ->color('primary'),
                                TextEntry::make('location')->label('Lieu')->placeholder('—'),
                                TextEntry::make('verdict')->label('Verdict')->badge()->placeholder('À analyser'),
                            ]),
                    ]),
                Section::make('Texte de l\'e-mail')
                    ->collapsible()
                    ->schema([
                        ViewEntry::make('body_text')
                            ->hiddenLabel()
                            ->view('filament.as-received', ['placeholder' => 'Pas de partie texte.']),
                    ]),
                Section::make('Code HTML de l\'e-mail')
                    ->description('Affiché comme du texte : l\'e-mail n\'est jamais rendu, ses images et ses liens ne sont pas chargés.')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        ViewEntry::make('body_html')
                            ->hiddenLabel()
                            ->view('filament.as-received', ['mono' => true, 'placeholder' => 'Pas de partie HTML.']),
                    ]),
                Section::make('En-têtes')
                    ->collapsible()
                    ->collapsed()
                    ->schema([
                        ViewEntry::make('headers_text')
                            ->hiddenLabel()
                            ->state(fn (AlertEmail $record): ?string => $record->headers === null ? null : json_encode($record->headers, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES))
                            ->view('filament.as-received', ['mono' => true, 'placeholder' => 'Aucun en-tête reçu.']),
                    ]),
            ]);
    }

    public static function status(AlertEmail $record): string
    {
        return match (true) {
            $record->error !== null => 'Erreur',
            $record->parsed_at !== null && $record->parser === AlertEmailExtractor::PARSER => 'Lu par l\'IA (repli)',
            $record->parsed_at !== null && $record->parser !== null => 'Lu par l\'analyseur '.match ($record->parser) {
                'linkedin' => 'LinkedIn',
                'freework' => 'Free-Work',
                default => $record->parser,
            },
            default => 'En attente du repli IA',
        };
    }

    public static function getPages(): array
    {
        return [
            'index' => ListAlertEmails::route('/'),
            'view' => ViewAlertEmail::route('/{record}'),
        ];
    }

    public static function canCreate(): bool
    {
        return false;
    }
}
