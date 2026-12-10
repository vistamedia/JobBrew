<?php

namespace App\Filament\Resources\SearchQueries;

use App\Filament\Resources\SearchQueries\Pages\CreateSearchQuery;
use App\Filament\Resources\SearchQueries\Pages\EditSearchQuery;
use App\Filament\Resources\SearchQueries\Pages\ListSearchQueries;
use App\Models\SearchQuery;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use UnitEnum;

/**
 * France Travail searches run by the robot at each run (decision 0045): domain,
 * place, radius and contracts for the site; keywords and broad title words to
 * choose the offers worth reading. A search is switched off, never deleted:
 * the offers it found keep their link to it.
 */
class SearchQueryResource extends Resource
{
    /** Professional domains of the site that may hold Emmanuel's jobs. */
    public const array DOMAINS = [
        'M18' => 'Informatique / Télécommunication (M18)',
        'E' => 'Communication / Multimédia (E)',
        'M14' => 'Conseil / Études (M14)',
        'M13' => 'Direction d\'entreprise (M13)',
        'M17' => 'Marketing / Stratégie commerciale (M17)',
    ];

    /** Contract types of the site. */
    public const array CONTRACTS = [
        'CDI' => 'CDI',
        'CDD' => 'CDD',
        'MIS' => 'Intérim',
        'SAI' => 'Saisonnier',
    ];

    protected static ?string $model = SearchQuery::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMagnifyingGlass;

    protected static string|UnitEnum|null $navigationGroup = 'Réglages';

    protected static ?int $navigationSort = 2;

    protected static ?string $navigationLabel = 'Recherches France Travail';

    protected static ?string $modelLabel = 'recherche France Travail';

    protected static ?string $pluralModelLabel = 'recherches France Travail';

    protected static ?string $breadcrumb = 'Recherches France Travail';

    protected static ?string $slug = 'recherches-france-travail';

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->columns(1)
            ->components([
                Section::make('Ce que le robot demande au site')
                    ->description('Le site de France Travail ferme aux robots la recherche par mots-clés : le robot cherche par domaine, lieu et contrat, puis trie les offres avec les mots-clés ci-dessous.')
                    ->columns(2)
                    ->schema([
                        TextInput::make('location')
                            ->label('Lieu')
                            ->helperText('Nom affiché dans le journal, par exemple « Paris ».')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('location_code')
                            ->label('Code du lieu')
                            ->helperText('Code INSEE d\'une commune (75056 pour Paris), ou numéro de département suivi de D (13D).')
                            ->required()
                            ->regex('/^(\d[\dAB]\d{3}|\d[\dAB]\d?D)$/')
                            ->validationMessages(['regex' => 'Code INSEE à 5 caractères (75056) ou département suivi de D (13D).'])
                            ->live(onBlur: true),
                        TextInput::make('radius_km')
                            ->label('Rayon autour de la commune')
                            ->integer()
                            ->minValue(0)
                            ->maxValue(100)
                            ->suffix('km')
                            ->visible(fn (Get $get): bool => preg_match('/^\d[\dAB]\d{3}$/', (string) $get('location_code')) === 1),
                        Select::make('domain')
                            ->label('Domaine professionnel')
                            ->options(self::DOMAINS)
                            ->default('M18')
                            ->required(),
                        CheckboxList::make('contracts')
                            ->label('Contrats')
                            ->options(self::CONTRACTS)
                            ->columns(4)
                            ->required(),
                    ]),
                Section::make('Ce que Laravel garde')
                    ->columns(2)
                    ->schema([
                        TagsInput::make('keywords')
                            ->label('Mots-clés')
                            ->helperText('Une offre dont l\'intitulé ou l\'extrait contient l\'un d\'eux est lue en entier.')
                            ->required(),
                        TagsInput::make('title_words')
                            ->label('Mots larges de l\'intitulé')
                            ->helperText('Une offre dont l\'intitulé contient l\'un d\'eux est lue aussi, et gardée seulement si son texte complet contient un mot-clé.'),
                        Toggle::make('active')
                            ->label('Recherche active')
                            ->default(true),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('id')
            ->columns([
                TextColumn::make('label')
                    ->label('Recherche')
                    ->state(fn (SearchQuery $record): string => $record->label()),
                TextColumn::make('domain')
                    ->label('Domaine')
                    ->formatStateUsing(fn (string $state): string => self::DOMAINS[$state] ?? $state),
                TextColumn::make('keywords')
                    ->label('Mots-clés')
                    ->badge()
                    ->wrap(),
                ToggleColumn::make('active')
                    ->label('Active'),
            ])
            ->recordActions([
                EditAction::make()->label('Modifier'),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSearchQueries::route('/'),
            'create' => CreateSearchQuery::route('/create'),
            'edit' => EditSearchQuery::route('/{record}/edit'),
        ];
    }
}
