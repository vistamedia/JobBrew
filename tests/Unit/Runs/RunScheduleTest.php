<?php

use App\Runs\RunSchedule;
use Carbon\CarbonImmutable;

/*
 * Run times and days (decision 0046): the latest time reached and the next one.
 */

function schedule(): RunSchedule
{
    return new RunSchedule(['07:30', '10:30', '13:30', '16:30', '19:30'], [1, 2, 3, 4, 5, 6]);
}

it('gives the latest run time reached', function (string $now, ?string $slot) {
    expect(schedule()->latestSlot(CarbonImmutable::parse($now))?->format('Y-m-d H:i'))->toBe($slot);
})->with([
    'during the day' => ['2026-12-10 11:00', '2026-12-10 10:30'],
    'exactly at a time' => ['2026-12-10 13:30', '2026-12-10 13:30'],
    'early morning: the evening before' => ['2026-12-10 06:00', '2026-12-09 19:30'],
    'Sunday: Saturday evening' => ['2026-12-13 15:00', '2026-12-12 19:30'],
    'Monday before the first time: Saturday evening' => ['2026-12-14 07:00', '2026-12-12 19:30'],
]);

it('gives the next run time', function (string $now, string $slot) {
    expect(schedule()->nextSlot(CarbonImmutable::parse($now))->format('Y-m-d H:i'))->toBe($slot);
})->with([
    ['2026-12-10 11:00', '2026-12-10 13:30'],
    ['2026-12-12 20:00', '2026-12-14 07:30'],
]);

it('has no run time when none is set', function () {
    $empty = new RunSchedule([], [1, 2, 3]);

    expect($empty->latestSlot(CarbonImmutable::parse('2026-12-10 11:00')))->toBeNull()
        ->and($empty->nextSlot(CarbonImmutable::parse('2026-12-10 11:00')))->toBeNull();
});
