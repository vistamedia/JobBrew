<?php

/*
 * The n8n workflows of n8n/workflows/ (decision 0050): exported without any
 * credential, referring only to the credentials that docker/n8n/init.sh
 * creates, and calling only routes of the Laravel API.
 */

function workflowFiles(): array
{
    return glob(dirname(__DIR__, 2).'/n8n/workflows/*.json');
}

function workflow(string $name): array
{
    return json_decode(file_get_contents(dirname(__DIR__, 2)."/n8n/workflows/{$name}"), true, flags: JSON_THROW_ON_ERROR);
}

it('exports the run workflow and its error workflow', function () {
    expect(array_map('basename', workflowFiles()))->toEqualCanonicalizing(['passage.json', 'erreur-de-passage.json'])
        ->and(workflow('passage.json'))->toMatchArray(['id' => 'JobBrewPassage01', 'active' => true])
        ->and(workflow('passage.json')['settings'])->toMatchArray(['executionOrder' => 'v1', 'errorWorkflow' => 'JobBrewErreurs01'])
        ->and(workflow('erreur-de-passage.json')['id'])->toBe('JobBrewErreurs01');
});

it('holds no credential, only references to the credentials created at start', function (string $file) {
    $content = file_get_contents($file);
    $references = [];

    foreach (json_decode($content, true)['nodes'] as $node) {
        foreach ($node['credentials'] ?? [] as $type => $credential) {
            expect(array_keys($credential))->toBe(['id', 'name']);
            $references[$type] = $credential['id'];
        }
    }

    expect($references)->each->toBeIn(['JobBrewApiToken1', 'JobBrewWebhook01', 'JobBrewGmail0001'])
        ->and($content)->not->toMatch('/"(token|secret|clientSecret|clientId|password|accessToken|apiKey)"\s*:/i')
        ->and($content)->not->toMatch('/[a-f0-9]{48,}/');
})->with(fn (): array => workflowFiles());

it('calls only routes of the Laravel API, on the Docker network', function (string $file) {
    $routes = ['schedule/should-run', 'search-queries', 'france-travail/responses', 'alerts/ingest', 'runs/{{ $json.run_id }}/finish', 'runs/abort'];

    foreach (json_decode(file_get_contents($file), true)['nodes'] as $node) {
        if ($node['type'] !== 'n8n-nodes-base.httpRequest' || $node['name'] === 'Lire la page') {
            continue;
        }

        $url = ltrim($node['parameters']['url'], '=');

        expect($url)->toStartWith('http://web/api/')
            ->and(substr($url, strlen('http://web/api/')))->toBeIn($routes)
            ->and($node['parameters']['genericAuthType'] ?? null)->toBe('httpBearerAuth');
    }
})->with(fn (): array => workflowFiles());

it('reads the pages the robot asks for, three seconds apart, and keeps them as text', function () {
    $node = collect(workflow('passage.json')['nodes'])->firstWhere('name', 'Lire la page');

    expect($node['parameters']['url'])->toBe('={{ $json.url }}')
        ->and($node['parameters']['options']['batching']['batch'])->toBe(['batchSize' => 1, 'batchInterval' => 3000])
        ->and($node['parameters']['options']['response']['response'])->toMatchArray(['fullResponse' => true, 'neverError' => true, 'responseFormat' => 'text'])
        ->and($node)->not->toHaveKey('credentials');
});

it('reads the e-mails of "Offres" without "Offres/traité", read or not, and labels them after Laravel accepted them', function () {
    $nodes = collect(workflow('passage.json')['nodes'])->keyBy('name');
    $connections = workflow('passage.json')['connections'];

    expect($nodes['E-mails à traiter']['parameters']['filters'])->toMatchArray(['q' => '-label:offres-traité', 'readStatus' => 'both'])
        ->and($nodes['E-mails à traiter']['parameters']['simple'])->toBeFalse()
        ->and($connections['Envoyer à Laravel']['main'][0][0]['node'])->toBe('Accepté ?')
        ->and($connections['Accepté ?']['main'][0][0]['node'])->toBe('Marquer traité')
        ->and($connections['Accepté ?']['main'][1])->toBe([]);
});

it('runs the robot, then Gmail, then the report: branches ordered from top to bottom', function () {
    $nodes = collect(workflow('passage.json')['nodes'])->keyBy('name');
    $branches = array_column(workflow('passage.json')['connections']['Passer ?']['main'][0], 'node');
    $heights = array_map(fn (string $name): int => $nodes[$name]['position'][1], $branches);

    expect($branches)->toBe(['Premières pages', 'Libellés Gmail', 'Bilan'])
        ->and($heights)->toBe(array_values(collect($heights)->sort()->all()));
});

it('connects every node and refers only to nodes that exist', function (string $file) {
    $workflow = json_decode(file_get_contents($file), true);
    $names = array_column($workflow['nodes'], 'name');

    foreach ($workflow['connections'] as $from => $outputs) {
        expect($from)->toBeIn($names);

        foreach ($outputs['main'] as $targets) {
            foreach ($targets as $target) {
                expect($target['node'])->toBeIn($names);
            }
        }
    }

    preg_match_all('/\$\(\'([^\']+)\'\)/u', json_encode($workflow, JSON_UNESCAPED_UNICODE), $matches);

    expect(array_unique($matches[1]))->each->toBeIn($names);
})->with(fn (): array => workflowFiles());
