<?php

namespace App\Filament\Pages;

use App\Models\CvVersion;
use App\Models\ProfileSetting;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Facades\DB;
use UnitEnum;

/**
 * Master profile: criteria, filters, writing rules, forbidden terms and the other
 * texts stored in profile_settings. Saving only touches the changed settings, and
 * each change keeps the previous version (decision 0029).
 *
 * @property-read Schema $form
 */
class ProfileCriteria extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static string|UnitEnum|null $navigationGroup = 'Profil maître';

    protected static ?int $navigationSort = 3;

    protected static ?string $navigationLabel = 'Critères et textes';

    protected static ?string $title = 'Critères et textes';

    protected static ?string $slug = 'criteres-et-textes';

    protected ?string $subheading = 'Critères de recherche, filtres, règles d\'écriture et interdits. Le tri et la rédaction lisent ces valeurs, jamais des valeurs écrites dans le code.';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public function mount(): void
    {
        $this->form->fill(
            ProfileSetting::query()->get()->mapWithKeys(fn (ProfileSetting $setting): array => [$setting->key => $setting->value])->all()
        );
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make('profile')
                    ->persistTabInQueryString()
                    ->tabs([
                        $this->positioningTab(),
                        $this->criteriaTab(),
                        $this->filtersTab(),
                        $this->writingTab(),
                        $this->forbiddenTab(),
                        $this->educationTab(),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')
                            ->label('Enregistrer')
                            ->submit('save')
                            ->keyBindings(['mod+s']),
                    ]),
                ]),
        ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $changed = 0;

        DB::transaction(function () use ($state, &$changed): void {
            foreach ($state as $key => $value) {
                $setting = ProfileSetting::query()->firstWhere('key', $key);

                if ($setting === null) {
                    $value = self::merge(null, $value);

                    if (self::hasContent($value)) {
                        ProfileSetting::query()->create(['key' => $key, 'value' => $value]);
                        $changed++;
                    }

                    continue;
                }

                $merged = self::merge($setting->value, $value);

                // Loose comparison: an untouched number may come back as a string.
                if ($merged == $setting->value) {
                    continue;
                }

                $setting->update(['value' => $merged]);
                $changed++;
            }
        });

        Notification::make()
            ->title($changed === 0 ? 'Aucun changement' : 'Critères enregistrés')
            ->body($changed === 0 ? null : 'La version précédente est gardée dans l\'historique.')
            ->success()
            ->send();
    }

    /**
     * Applies the edited value onto the stored one.
     *
     * - Objects are merged key by key, so a sub-key the form does not show is kept.
     * - Lists are replaced as a whole.
     * - The form gives every item all of its fields: an empty field or list the
     *   stored value did not have is left out, so an untouched form changes nothing.
     */
    public static function merge(mixed $stored, mixed $edited): mixed
    {
        if (! is_array($edited)) {
            return $edited;
        }

        if (array_is_list($edited)) {
            $storedItems = is_array($stored) && array_is_list($stored) ? $stored : [];

            return array_map(
                fn (mixed $item, int $index): mixed => self::merge($storedItems[$index] ?? null, $item),
                $edited,
                array_keys($edited),
            );
        }

        if (is_array($stored) && $stored !== [] && array_is_list($stored)) {
            return $edited;
        }

        $result = is_array($stored) ? $stored : [];

        foreach ($edited as $key => $value) {
            if (($value === null || $value === []) && ! array_key_exists($key, $result)) {
                continue;
            }

            $result[$key] = self::merge($result[$key] ?? null, $value);
        }

        return $result;
    }

    private static function hasContent(mixed $value): bool
    {
        return is_array($value)
            ? collect($value)->contains(fn (mixed $item): bool => self::hasContent($item))
            : filled($value);
    }

    private function positioningTab(): Tab
    {
        return Tab::make('Positionnement')
            ->icon(Heroicon::OutlinedUser)
            ->schema([
                Section::make('Identité')
                    ->columns(3)
                    ->schema([
                        TextInput::make('identity.name')->label('Nom'),
                        TextInput::make('identity.available')->label('Disponibilité'),
                        TextInput::make('identity.video_calls')->label('Entretiens à distance'),
                        Repeater::make('identity.languages')
                            ->label('Langues')
                            ->columns(2)
                            ->columnSpanFull()
                            ->addActionLabel('Ajouter une langue')
                            ->schema([
                                TextInput::make('language')->label('Langue')->required(),
                                TextInput::make('level')->label('Niveau'),
                            ]),
                    ]),
                Section::make('Positionnement')
                    ->schema([
                        Textarea::make('positioning.summary')->label('Résumé')->rows(3),
                        Repeater::make('positioning.strengths')
                            ->label('Points forts')
                            ->addActionLabel('Ajouter un point fort')
                            ->schema([
                                TextInput::make('label')->label('Intitulé')->required(),
                                Textarea::make('text')->label('Détail')->rows(2),
                            ]),
                        Textarea::make('pitch')->label('Accroche')->rows(3),
                    ]),
                Section::make('Rythme')
                    ->columns(2)
                    ->schema([
                        TextInput::make('working_time')->label('Temps de travail'),
                        Textarea::make('pace')->label('Rythme des candidatures')->rows(2),
                    ]),
            ]);
    }

    private function criteriaTab(): Tab
    {
        return Tab::make('Critères')
            ->icon(Heroicon::OutlinedMapPin)
            ->schema([
                Repeater::make('target_roles')
                    ->label('Postes visés')
                    ->columns(3)
                    ->addActionLabel('Ajouter un poste')
                    ->schema([
                        TextInput::make('title')->label('Intitulé')->required(),
                        self::integer('priority')->label('Priorité'),
                        Select::make('cv_version')
                            ->label('Version du CV')
                            ->options(fn (): array => CvVersion::query()->pluck('name', 'key')->all()),
                    ]),
                Repeater::make('locations')
                    ->label('Lieux')
                    ->helperText('Le filtre de lieu accepte une ville et son rayon, un département entier, ou le télétravail complet.')
                    ->columns(3)
                    ->addActionLabel('Ajouter un lieu')
                    ->schema([
                        TextInput::make('label')->label('Nom')->required(),
                        TextInput::make('city')->label('Ville'),
                        TextInput::make('postcode')->label('Code postal'),
                        self::integer('radius_km')->label('Rayon (km)'),
                        TextInput::make('department')->label('Département')->helperText('Code, par exemple 13.'),
                        Select::make('remote')->label('Télétravail')->options(['full' => 'Télétravail complet accepté'])->placeholder('—'),
                        TextInput::make('note')->label('Remarque')->columnSpanFull(),
                    ]),
                Section::make('Contrats')
                    ->columns(3)
                    ->schema([
                        TagsInput::make('contracts.preferred')->label('Préférés'),
                        TagsInput::make('contracts.accepted')->label('Acceptés'),
                        TagsInput::make('contracts.excluded')->label('Exclus'),
                        Textarea::make('contracts.note')->label('Remarque')->rows(2)->columnSpanFull(),
                    ]),
                Section::make('Salaire')
                    ->columns(5)
                    ->schema([
                        self::integer('salary.floor')->label('Plancher')->suffix('€'),
                        self::integer('salary.target_min')->label('Cible minimum')->suffix('€'),
                        self::integer('salary.target_max')->label('Cible maximum')->suffix('€'),
                        TextInput::make('salary.basis')->label('Base'),
                        TextInput::make('salary.currency')->label('Devise'),
                    ]),
                Section::make('Entreprises')
                    ->columns(3)
                    ->schema([
                        TextInput::make('companies.size')->label('Taille'),
                        TextInput::make('companies.sector')->label('Secteur'),
                        Toggle::make('companies.consulting_firms_accepted')->label('ESN acceptées')->inline(false),
                        Textarea::make('companies.note')->label('Remarque')->rows(2)->columnSpanFull(),
                    ]),
            ]);
    }

    private function filtersTab(): Tab
    {
        return Tab::make('Filtres et verdicts')
            ->icon(Heroicon::OutlinedFunnel)
            ->schema([
                Repeater::make('exclusion_filters')
                    ->label('Filtres rédhibitoires')
                    ->helperText('Appliqués sans IA : une offre qui en déclenche un reçoit le verdict « Non » avec la règle en cause. Les mots-clés se comparent sans majuscules ni accents, mot entier : dans l\'intitulé (infrastructure, stack, framework), le contrat ou, à défaut, l\'intitulé (contrat) ; pour le lieu, ce sont les expressions du télétravail complet. Le lieu et le salaire lisent aussi l\'onglet « Critères ».')
                    ->columns(3)
                    ->addActionLabel('Ajouter un filtre')
                    ->schema([
                        TextInput::make('key')->label('Clé')->required(),
                        Textarea::make('rule')->label('Règle')->rows(2)->columnSpan(2),
                        TagsInput::make('keywords')->label('Mots-clés')->placeholder('Ajouter un mot-clé')->columnSpan(2),
                        TagsInput::make('exceptions')->label('Sauf si l\'intitulé contient')->placeholder('Ajouter une exception'),
                    ]),
                Section::make('Règles de verdict')
                    ->columns(2)
                    ->schema([
                        Textarea::make('verdict_rules.yes')->label('Oui')->rows(2),
                        Textarea::make('verdict_rules.maybe')->label('Peut-être')->rows(2),
                        Textarea::make('verdict_rules.no')->label('Non')->rows(2),
                        Textarea::make('verdict_rules.dedupe')->label('Doublons')->rows(2),
                    ]),
                Repeater::make('not_claimed')
                    ->label('Compétences non revendiquées')
                    ->helperText('Ce que le profil ne revendique pas : signalé comme écart, jamais mis en avant.')
                    ->simple(TextInput::make('item')->label('Compétence')->required())
                    ->addActionLabel('Ajouter'),
            ]);
    }

    private function writingTab(): Tab
    {
        return Tab::make('Écriture')
            ->icon(Heroicon::OutlinedPencilSquare)
            ->schema([
                Section::make('Lettres')
                    ->columns(4)
                    ->schema([
                        self::integer('writing_rules.letter.length_words.0')->label('Mots minimum'),
                        self::integer('writing_rules.letter.length_words.1')->label('Mots maximum'),
                        TextInput::make('writing_rules.letter.address')->label('Adresse'),
                        TextInput::make('writing_rules.letter.tone')->label('Ton'),
                        TextInput::make('writing_rules.letter.signature')->label('Signature')->columnSpan(2),
                        Grid::make(2)
                            ->columnSpanFull()
                            ->schema([
                                Repeater::make('writing_rules.letter.must_include')
                                    ->label('À inclure')
                                    ->simple(Textarea::make('item')->label('Élément')->rows(2)->required())
                                    ->addActionLabel('Ajouter'),
                                Repeater::make('writing_rules.letter.must_not')
                                    ->label('À éviter')
                                    ->simple(Textarea::make('item')->label('Élément')->rows(2)->required())
                                    ->addActionLabel('Ajouter'),
                            ]),
                    ]),
                Section::make('CV')
                    ->schema([
                        Textarea::make('writing_rules.cv.choose')->label('Choix de la version')->rows(2),
                        Grid::make(2)->schema([
                            Repeater::make('writing_rules.cv.allowed')
                                ->label('Adaptations permises')
                                ->simple(TextInput::make('item')->label('Adaptation')->required())
                                ->addActionLabel('Ajouter'),
                            Repeater::make('writing_rules.cv.forbidden')
                                ->label('Adaptations interdites')
                                ->simple(TextInput::make('item')->label('Adaptation')->required())
                                ->addActionLabel('Ajouter'),
                        ]),
                    ]),
            ]);
    }

    private function forbiddenTab(): Tab
    {
        return Tab::make('Interdits')
            ->icon(Heroicon::OutlinedNoSymbol)
            ->schema([
                TagsInput::make('forbidden_terms')
                    ->label('Termes interdits')
                    ->helperText('Recherchés dans chaque lettre générée : une lettre qui en contient un n\'est pas proposée à la copie avant correction.')
                    ->placeholder('Ajouter un terme'),
                Repeater::make('forbidden_rules')
                    ->label('Ce qui ne doit jamais être écrit')
                    ->helperText('Ajouté à chaque demande faite à l\'IA.')
                    ->columns(3)
                    ->addActionLabel('Ajouter une règle')
                    ->schema([
                        TextInput::make('subject')->label('Sujet')->required(),
                        Textarea::make('rule')->label('Règle')->rows(2)->columnSpan(2),
                    ]),
            ]);
    }

    private function educationTab(): Tab
    {
        return Tab::make('Formation et suivi')
            ->icon(Heroicon::OutlinedAcademicCap)
            ->schema([
                Repeater::make('education')
                    ->label('Formation')
                    ->columns(4)
                    ->addActionLabel('Ajouter un diplôme')
                    ->schema([
                        self::integer('year')->label('Année'),
                        TextInput::make('degree')->label('Diplôme')->required(),
                        TextInput::make('school')->label('École'),
                        TextInput::make('equivalent')->label('Niveau'),
                    ]),
                Section::make('Suivi des candidatures')
                    ->columns(3)
                    ->schema([
                        TagsInput::make('tracking.statuses')->label('Statuts')->columnSpan(2),
                        self::integer('tracking.follow_up_days')->label('Relance après')->suffix('jours'),
                    ]),
                Repeater::make('pending')
                    ->label('Informations à compléter')
                    ->columns(3)
                    ->addActionLabel('Ajouter')
                    ->schema([
                        TextInput::make('subject')->label('Sujet')->required(),
                        Textarea::make('detail')->label('Détail')->rows(2)->columnSpan(2),
                    ]),
            ]);
    }

    /**
     * Whole number field that keeps an integer in the stored JSON.
     */
    private static function integer(string $name): TextInput
    {
        return TextInput::make($name)
            ->integer()
            ->dehydrateStateUsing(fn (mixed $state): ?int => blank($state) ? null : (int) $state);
    }
}
