<?php

/*
 * The n8n workflows of n8n/workflows/ (decisions 0050 and 0061): exported
 * without any credential, referring only to the credentials that
 * docker/n8n/init.sh creates, and calling only routes of the Laravel API.
 */

function workflowFiles(): array
{
    return glob(dirname(__DIR__, 2).'/n8n/workflows/*.json');
}

function workflow(string $name): array
{
    return json_decode(file_get_contents(dirname(__DIR__, 2)."/n8n/workflows/{$name}"), true, flags: JSON_THROW_ON_ERROR);
}

it('exports the run workflow, its error workflow and the notification workflow', function () {
    expect(array_map('basename', workflowFiles()))->toEqualCanonicalizing(['passage.json', 'erreur-de-passage.json', 'notifications.json'])
        ->and(workflow('passage.json'))->toMatchArray(['id' => 'JobBrewPassage01', 'active' => true])
        ->and(workflow('passage.json')['settings'])->toMatchArray(['executionOrder' => 'v1', 'errorWorkflow' => 'JobBrewErreurs01'])
        ->and(workflow('erreur-de-passage.json')['id'])->toBe('JobBrewErreurs01')
        ->and(workflow('notifications.json'))->toMatchArray(['id' => 'JobBrewNotifier1', 'name' => 'JobBrew — Notifications', 'active' => true])
        ->and(workflow('notifications.json')['settings'])->toMatchArray(['executionOrder' => 'v1'])
        ->and(workflow('notifications.json')['settings'])->not->toHaveKey('errorWorkflow');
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

    expect($references)->each->toBeIn(['JobBrewApiToken1', 'JobBrewWebhook01', 'JobBrewGmail0001', 'JobBrewSmtp00001', 'JobBrewTelegram1'])
        ->and($content)->not->toMatch('/"(token|secret|clientSecret|clientId|password|accessToken|apiKey)"\s*:/i')
        ->and($content)->not->toMatch('/[a-f0-9]{48,}/');
})->with(fn (): array => workflowFiles());

it('calls only routes of the Laravel API, on the Docker network', function (string $file) {
    $routes = ['schedule/should-run', 'search-queries', 'france-travail/responses', 'alerts/ingest', 'runs/{{ $json.run_id }}/finish', 'runs/abort'];

    foreach (json_decode(file_get_contents($file), true)['nodes'] as $node) {
        // The robot reads the pages Laravel names; ntfy is reached at the server of the settings.
        if ($node['type'] !== 'n8n-nodes-base.httpRequest' || in_array($node['name'], ['Lire la page', 'Envoyer sur ntfy'], true)) {
            continue;
        }

        $url = ltrim($node['parameters']['url'], '=');

        expect($url)->toStartWith('http://web/api/')
            ->and(substr($url, strlen('http://web/api/')))->toBeIn($routes)
            ->and($node['parameters']['genericAuthType'] ?? null)->toBe('httpBearerAuth');
    }
})->with(fn (): array => array_values(array_filter(workflowFiles(), fn (string $file): bool => basename($file) !== 'notifications.json')));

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

describe('notifications (decision 0061)', function () {
    it('takes the notify webhook behind the secret header, and answers once every channel was tried', function () {
        $nodes = collect(workflow('notifications.json')['nodes'])->keyBy('name');

        expect($nodes['Webhook notify']['parameters'])->toMatchArray(['httpMethod' => 'POST', 'path' => 'notify', 'authentication' => 'headerAuth', 'responseMode' => 'responseNode'])
            ->and($nodes['Webhook notify']['credentials']['httpHeaderAuth']['id'])->toBe('JobBrewWebhook01')
            ->and($nodes['Réponse à Laravel']['type'])->toBe('n8n-nodes-base.respondToWebhook');
    });

    it('tries each channel asked for in its own branch, the answer last: branches ordered from top to bottom', function () {
        $workflow = workflow('notifications.json');
        $nodes = collect($workflow['nodes'])->keyBy('name');
        $branches = array_column($workflow['connections']['Message']['main'][0], 'node');
        $heights = array_map(fn (string $name): int => $nodes[$name]['position'][1], $branches);

        expect($branches)->toBe(['E-mail demandé ?', 'Telegram demandé ?', 'ntfy demandé ?', 'Résultats'])
            ->and($heights)->toBe(array_values(collect($heights)->sort()->all()));

        foreach (['E-mail demandé ?' => ['email', 'Envoyer par e-mail'], 'Telegram demandé ?' => ['telegram', 'Envoyer sur Telegram'], 'ntfy demandé ?' => ['ntfy', 'Envoyer sur ntfy']] as $if => [$channel, $send]) {
            expect($nodes[$if]['parameters']['conditions']['conditions'][0]['leftValue'])->toContain("includes('{$channel}')")
                ->and($workflow['connections'][$if]['main'][0][0]['node'])->toBe($send)
                ->and($workflow['connections'][$if]['main'][1])->toBe([])
                ->and($nodes[$send]['onError'])->toBe('continueRegularOutput');
        }

        expect($nodes['Résultats']['parameters']['jsCode'])->toContain("email: 'Envoyer par e-mail'", "telegram: 'Envoyer sur Telegram'", "ntfy: 'Envoyer sur ntfy'");
    });

    it('sends what Laravel wrote, without the n8n attribution', function () {
        $nodes = collect(workflow('notifications.json')['nodes'])->keyBy('name');

        expect($nodes['Envoyer par e-mail']['parameters'])->toMatchArray([
            'fromEmail' => '={{ $json.email.from }}',
            'toEmail' => '={{ $json.email.to }}',
            'subject' => '={{ $json.email.subject }}',
            'emailFormat' => 'both',
            'text' => '={{ $json.email.text }}',
            'html' => '={{ $json.email.html }}',
            'options' => ['appendAttribution' => false],
        ])
            ->and($nodes['Envoyer par e-mail']['credentials']['smtp']['id'])->toBe('JobBrewSmtp00001')
            ->and($nodes['Envoyer sur Telegram']['parameters'])->toMatchArray(['chatId' => '={{ $json.telegram.chat_id }}', 'text' => '={{ $json.telegram.text }}'])
            ->and($nodes['Envoyer sur Telegram']['parameters']['additionalFields'])->toMatchArray(['appendAttribution' => false, 'parse_mode' => 'HTML'])
            ->and($nodes['Envoyer sur Telegram']['credentials']['telegramApi']['id'])->toBe('JobBrewTelegram1')
            ->and($nodes['Envoyer sur ntfy']['parameters'])->toMatchArray(['method' => 'POST', 'url' => '={{ $json.ntfy.server }}', 'jsonBody' => '={{ JSON.stringify($json.ntfy.body) }}'])
            ->and($nodes['Envoyer sur ntfy'])->not->toHaveKey('credentials')
            ->and(json_encode(workflow('notifications.json')))->not->toContain('http:\/\/web\/api');
    });
});
