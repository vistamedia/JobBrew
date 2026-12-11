<?php

use App\Ai\AiClients;
use App\Enums\AiDriver;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\FakeAiClient;
use Tests\TestCase;

/*
 * Feature and browser tests run on the MySQL test database, reset for each test
 * (decisions 0004 and 0012). Integration tests manage the database themselves.
 */
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature', 'Browser');

pest()->extend(TestCase::class)
    ->in('Integration');

pest()->browser()->timeout(10_000);

/**
 * Puts a fake AI driver in place, answering the given objects or exceptions in order (decision 0057).
 *
 * @param  list<array<string, mixed>|Throwable>  $answers
 */
function fakeAi(array $answers, AiDriver $driver = AiDriver::ClaudeCode): FakeAiClient
{
    $fake = new FakeAiClient($driver, $answers);
    app(AiClients::class)->fake($fake);
    Setting::put(Setting::AI_DRIVER, $driver->value);

    return $fake;
}
