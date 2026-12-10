<?php

use Illuminate\Support\Facades\File;

/*
 * "docs:schema" rebuilds the test database itself: no RefreshDatabase here.
 */

beforeEach(function () {
    $this->document = sys_get_temp_dir().'/jobbrew-schema-'.uniqid().'.md';
    config(['jobbrew.docs.schema_document' => $this->document]);
});

afterEach(function () {
    File::delete($this->document);
});

it('documents every table and column from the migrations', function () {
    $this->artisan('docs:schema')->assertSuccessful();

    $markdown = File::get($this->document);

    expect($markdown)
        ->toContain('```mermaid', 'erDiagram')
        ->toContain('### `users`', '### `sessions`', '### `failed_jobs`', '### `job_batches`')
        ->toContain('| `email` | `varchar(255)` | non |  | Login e-mail address. |')
        ->toContain('unique (`email`)')
        ->not->toContain('non documenté')
        ->not->toContain('### `migrations`');
});

it('passes the check when up to date and fails when stale', function () {
    $this->artisan('docs:schema')->assertSuccessful();
    $this->artisan('docs:schema --check')->assertSuccessful();

    File::append($this->document, "\nmodifié à la main\n");

    $this->artisan('docs:schema --check')->assertFailed();
});

it('never rebuilds a database that is not a test database', function () {
    config(['jobbrew.docs.test_database' => 'jobbrew']);

    $this->artisan('docs:schema')
        ->expectsOutputToContain("n'est pas une base de test")
        ->assertFailed();
});
