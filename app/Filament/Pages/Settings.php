<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use App\Runs\RunSchedule;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/**
 * Application settings (table "settings"): run times and days (decision 0046),
 * repost and recycled offer thresholds (decision 0040). Notifications and the
 * AI driver come with steps 5 and 6.
 *
 * @property-read Schema $form
 */
class Settings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static string|UnitEnum|null $navigationGroup = 'Réglages';

    protected static ?int $navigationSort = 1;

    protected static ?string $navigationLabel = 'Paramètres';

    protected static ?string $title = 'Paramètres';

    protected static ?string $slug = 'parametres';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    /** ISO-8601 day numbers and their French names. */
    private const array DAYS = [1 => 'Lundi', 2 => 'Mardi', 3 => 'Mercredi', 4 => 'Jeudi', 5 => 'Vendredi', 6 => 'Samedi', 7 => 'Dimanche'];

    public function mount(): void
    {
        $this->form->fill([
            Setting::RUN_TIMES => Setting::runTimes(),
            Setting::RUN_DAYS => array_map('strval', Setting::runDays()),
            Setting::REPOST_SIMILARITY => Setting::integer(Setting::REPOST_SIMILARITY, 90),
            Setting::RECYCLED_DAYS => Setting::integer(Setting::RECYCLED_DAYS, 60),
            Setting::RECYCLED_REPOSTS => Setting::integer(Setting::RECYCLED_REPOSTS, 3),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('Passages')
                    ->description(fn (): string => 'n8n se réveille toutes les 30 minutes et demande à Laravel s\'il doit passer : oui si un horaire est atteint depuis le dernier passage réussi. Un passage en échec est retenté à l\'horaire suivant, ou tout de suite depuis l\'écran « Passages ». '.$this->nextRun())
                    ->columns(2)
                    ->schema([
                        TagsInput::make(Setting::RUN_TIMES)
                            ->label('Horaires')
                            ->helperText('Au format HH:MM, par exemple 07:30. Appuyez sur Entrée après chaque horaire.')
                            ->placeholder('Ajouter un horaire')
                            ->nestedRecursiveRules(['regex:/^([01]\d|2[0-3]):[0-5]\d$/'])
                            ->validationMessages(['*.regex' => 'Chaque horaire s\'écrit HH:MM, par exemple 07:30.'])
                            ->required(),
                        CheckboxList::make(Setting::RUN_DAYS)
                            ->label('Jours')
                            ->options(self::DAYS)
                            ->columns(3)
                            ->required(),
                    ]),
                Section::make('Republications et offres recyclées')
                    ->description('Une offre presque identique à une offre connue compte comme une republication. Une offre en ligne depuis longtemps, ou souvent republiée, reçoit le badge « Ancienne ou recyclée », sans que son verdict change.')
                    ->columns(3)
                    ->schema([
                        TextInput::make(Setting::REPOST_SIMILARITY)
                            ->label('Similarité des textes')
                            ->helperText('Au-dessus de ce seuil, deux textes intégraux désignent la même offre.')
                            ->integer()
                            ->minValue(50)
                            ->maxValue(100)
                            ->suffix('%')
                            ->required(),
                        TextInput::make(Setting::RECYCLED_DAYS)
                            ->label('En ligne depuis plus de')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(730)
                            ->suffix('jours')
                            ->required(),
                        TextInput::make(Setting::RECYCLED_REPOSTS)
                            ->label('Ou republiée au moins')
                            ->integer()
                            ->minValue(1)
                            ->maxValue(100)
                            ->suffix('fois')
                            ->required(),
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

        foreach ([Setting::REPOST_SIMILARITY, Setting::RECYCLED_DAYS, Setting::RECYCLED_REPOSTS] as $key) {
            Setting::put($key, (int) $state[$key]);
        }

        $times = array_values(array_unique(array_map('trim', (array) $state[Setting::RUN_TIMES])));
        sort($times);
        $days = array_map('intval', (array) $state[Setting::RUN_DAYS]);
        sort($days);

        Setting::put(Setting::RUN_TIMES, $times);
        Setting::put(Setting::RUN_DAYS, $days);

        $this->form->fill([...$state, Setting::RUN_TIMES => $times, Setting::RUN_DAYS => array_map('strval', $days)]);

        Notification::make()->title('Paramètres enregistrés')->body($this->nextRun())->success()->send();
    }

    private function nextRun(): string
    {
        $next = RunSchedule::fromSettings()->nextSlot(now());

        return $next === null ? 'Aucun passage planifié.' : 'Prochain passage : '.$next->translatedFormat('l j F à H:i').'.';
    }
}
