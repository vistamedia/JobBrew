<?php

use Illuminate\Foundation\Testing\RefreshDatabase;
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
