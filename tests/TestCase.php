<?php

namespace Tests;

use App\Ai\AiClients;
use App\Enums\AiDriver;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Support\FakeAiClient;

abstract class TestCase extends BaseTestCase
{
    /**
     * Refuses to run against any database but the test one: RefreshDatabase wipes it.
     */
    public function createApplication()
    {
        $app = parent::createApplication();

        $connection = $app['config']->get('database.default');
        $database = $app['config']->get("database.connections.{$connection}.database");
        $expected = $app['config']->get('jobbrew.docs.test_database');

        if ($database !== $expected) {
            throw new RuntimeException("Tests must run on the \"{$expected}\" database, not \"{$database}\".");
        }

        return $app;
    }

    /**
     * No test reaches Claude: both drivers are replaced by unconfigured fakes,
     * which send nothing; a test that needs answers calls fakeAi().
     */
    protected function setUp(): void
    {
        parent::setUp();

        $clients = $this->app->make(AiClients::class);
        $clients->fake(FakeAiClient::unconfigured(AiDriver::ClaudeCode));
        $clients->fake(FakeAiClient::unconfigured(AiDriver::AnthropicApi));
    }
}
