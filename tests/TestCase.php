<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use RuntimeException;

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
}
