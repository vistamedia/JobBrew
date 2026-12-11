<?php

/*
 * JobBrew is free software under the GNU GPL v3 only (decision 0077).
 */

it('ships the official text of the GNU GPL v3', function () {
    $license = file_get_contents(dirname(__DIR__, 2).'/LICENSE');

    expect($license)
        ->toStartWith("                    GNU GENERAL PUBLIC LICENSE\n                       Version 3, 29 June 2007\n")
        ->toContain('Copyright (C) 2007 Free Software Foundation, Inc. <https://fsf.org/>', 'END OF TERMS AND CONDITIONS');
});

it('declares the same licence in composer.json and the README', function () {
    $composer = json_decode(file_get_contents(dirname(__DIR__, 2).'/composer.json'), true);

    expect($composer['license'])->toBe('GPL-3.0-only')
        ->and(file_get_contents(dirname(__DIR__, 2).'/README.md'))->toContain('version 3 (GPL-3.0-only)', '[LICENSE](LICENSE)');
});
