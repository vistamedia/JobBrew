<?php

namespace Tests;

use App\Ai\AiClients;
use App\Enums\AiDriver;
use App\Notifications\NotificationTransport;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;
use Tests\Support\FakeAiClient;
use Tests\Support\FakeNotificationTransport;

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
     *
     * No test reaches n8n either: notifications go to a fake transport, which
     * records them (fakeNotifications() gives it).
     */
    protected function setUp(): void
    {
        parent::setUp();

        $clients = $this->app->make(AiClients::class);
        $clients->fake(FakeAiClient::unconfigured(AiDriver::ClaudeCode));
        $clients->fake(FakeAiClient::unconfigured(AiDriver::AnthropicApi));

        $this->app->instance(NotificationTransport::class, new FakeNotificationTransport);
    }
}
