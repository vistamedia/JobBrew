<?php

use App\Notifications\NotificationSettings;
use Carbon\CarbonImmutable;

/*
 * Quiet hours (decision 0063): [start, end[, across midnight when the start
 * comes after the end; none when start and end are equal or missing.
 */

function quietHours(?string $start, ?string $end): NotificationSettings
{
    return new NotificationSettings([], '', '', 'https://ntfy.sh', 'jobbrew-test', $start, $end);
}

it('spans midnight when the start comes after the end', function (string $time, bool $quiet) {
    expect(quietHours('21:00', '07:00')->isQuiet(CarbonImmutable::parse("2026-12-10 {$time}")))->toBe($quiet);
})->with([
    ['20:59', false],
    ['21:00', true],
    ['00:00', true],
    ['06:59', true],
    ['07:00', false],
    ['12:00', false],
]);

it('stays within the day when the start comes before the end', function (string $time, bool $quiet) {
    expect(quietHours('12:00', '14:00')->isQuiet(CarbonImmutable::parse("2026-12-10 {$time}")))->toBe($quiet);
})->with([
    ['11:59', false],
    ['12:00', true],
    ['13:59', true],
    ['14:00', false],
]);

it('has none when start and end are equal or missing', function (?string $start, ?string $end) {
    expect(quietHours($start, $end)->isQuiet(CarbonImmutable::parse('2026-12-10 23:00')))->toBeFalse()
        ->and(quietHours($start, $end)->quietHoursLabel())->toBe('aucune');
})->with([
    ['22:00', '22:00'],
    [null, '07:00'],
    [null, null],
]);

it('reads the hours the French way', function () {
    expect(quietHours('21:30', '07:00')->quietHoursLabel())->toBe('de 21 h 30 à 7 h')
        ->and(NotificationSettings::frenchTime('00:05'))->toBe('0 h 05');
});
