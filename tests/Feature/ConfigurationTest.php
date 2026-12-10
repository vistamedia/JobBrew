<?php

use Illuminate\Support\Facades\Artisan;

it('runs in the Europe/Paris timezone', function () {
    expect(config('app.timezone'))->toBe('Europe/Paris')
        ->and(date_default_timezone_get())->toBe('Europe/Paris');
});

it('speaks French', function () {
    expect(app()->getLocale())->toBe('fr')
        ->and(__('validation.required', ['attribute' => 'nom']))->toBe('Le champ nom est obligatoire.');
});

it('schedules the nightly backup and its catch-up (decision 0018)', function () {
    $this->withoutMockingConsoleOutput();
    Artisan::call('schedule:list');

    $schedule = preg_replace('/[\s.]+/', ' ', Artisan::output());

    expect($schedule)
        ->toContain('0 3 * * * php artisan app:backup Next')
        ->toContain('30 * * * * php artisan app:backup --if-older-than=25 Next');
});
