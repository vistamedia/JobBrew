<?php

namespace App\Filament\Resources\Skills\Pages;

use App\Filament\Resources\Skills\SkillResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListSkills extends ListRecords
{
    protected static string $resource = SkillResource::class;

    protected ?string $subheading = "Niveaux et preuves du profil maître. L'analyse n'estime jamais une compétence au-dessus de ce niveau.";

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
        ];
    }
}
