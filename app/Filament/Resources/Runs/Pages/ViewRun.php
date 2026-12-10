<?php

namespace App\Filament\Resources\Runs\Pages;

use App\Filament\Actions\RunNowAction;
use App\Filament\Resources\Runs\RunResource;
use App\Models\Run;
use Filament\Resources\Pages\ViewRecord;

class ViewRun extends ViewRecord
{
    protected static string $resource = RunResource::class;

    protected static ?string $breadcrumb = 'Passage';

    public function getTitle(): string
    {
        return 'Passage n° '.$this->getRecord()->getKey();
    }

    protected function resolveRecord(int|string $key): Run
    {
        return Run::query()->findOrFail($key);
    }

    protected function getHeaderActions(): array
    {
        return [
            RunNowAction::retry()->record($this->getRecord()),
        ];
    }
}
