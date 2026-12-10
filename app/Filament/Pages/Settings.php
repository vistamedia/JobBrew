<?php

namespace App\Filament\Pages;

use App\Models\Setting;
use BackedEnum;
use Filament\Actions\Action;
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
 * Application settings (table "settings"). Step 3 brings the repost and
 * recycled offer thresholds (decision 0040); run times, notifications and
 * the AI driver come with steps 4 to 6.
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

    public function mount(): void
    {
        $this->form->fill([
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
        foreach ($this->form->getState() as $key => $value) {
            Setting::put($key, (int) $value);
        }

        Notification::make()->title('Paramètres enregistrés')->success()->send();
    }
}
