<?php

use App\Analysis\AlertEmailText;
use App\Enums\AiCallStatus;
use App\Enums\AiPurpose;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Jobs\ProcessAlertEmail;
use App\Models\AiCall;
use App\Models\AlertEmail;
use App\Models\Offer;
use App\Models\Run;
use Tests\Support\AnalysisFixtures;

/*
 * AI fallback for an alert e-mail of a platform without parser (decisions
 * 0042 and 0059): Claude lists the offers, each one is checked against the
 * e-mail before it is kept. Fictional e-mail and platform.
 */

const UNKNOWN_ALERT_TEXT = <<<'TEXT'
Bonjour Camille,

3 nouvelles offres pour votre alerte « PHP Lyon » :

Développeuse PHP Joomla
Ocrelune · Villeurbanne · CDI
Salaire : 42 à 48 k€
https://emploi-demo.example/offres/8812?utm_source=alerte

Lead développeur Laravel
Verdanix · Lyon 3e · CDI
https://emploi-demo.example/offres/8813

Gérer mes alertes : https://emploi-demo.example/compte/alertes
TEXT;

function unknownAlert(array $overrides = []): AlertEmail
{
    return AlertEmail::create([
        'message_id' => 'demo-gmail-ai-0001',
        'sender' => 'Alertes Emploi Démo <alertes@emploi-demo.example>',
        'subject' => '3 nouvelles offres pour « PHP Lyon »',
        'received_at' => now()->subHour(),
        'headers' => ['From' => 'Alertes Emploi Démo <alertes@emploi-demo.example>'],
        'body_text' => UNKNOWN_ALERT_TEXT,
        'body_html' => '<p>Voir le texte</p>',
        ...$overrides,
    ]);
}

function extraction(array $offers, bool $isJobAlert = true): array
{
    return ['is_job_alert' => $isJobAlert, 'offers' => $offers];
}

beforeEach(function () {
    AnalysisFixtures::profile();
});

it('reads the offers of an e-mail without parser, and keeps only those written in the e-mail', function () {
    $run = Run::create(['trigger' => 'manual', 'status' => 'running', 'started_at' => now()]);
    $email = unknownAlert(['run_id' => $run->id]);
    $fake = fakeAi([extraction([
        ['title' => 'Développeuse PHP Joomla', 'company' => 'Ocrelune', 'location' => 'Villeurbanne', 'contract' => 'CDI', 'url' => 'https://emploi-demo.example/offres/8812?utm_source=alerte', 'excerpt' => 'Salaire : 42 à 48 k€'],
        ['title' => 'Lead développeur Laravel', 'company' => 'Verdanix', 'location' => 'Lyon 3e', 'contract' => 'CDI', 'url' => 'https://emploi-demo.example/offres/8813', 'excerpt' => ''],
        // Made up: not in the e-mail.
        ['title' => 'Architecte Java', 'company' => 'Inventée', 'location' => 'Paris', 'contract' => 'CDI', 'url' => 'https://emploi-demo.example/offres/9999', 'excerpt' => ''],
        // Its link was changed.
        ['title' => 'Lead développeur Laravel', 'company' => 'Verdanix', 'location' => 'Lyon 3e', 'contract' => 'CDI', 'url' => 'https://emploi-demo.example/offres/8813-modifie', 'excerpt' => ''],
    ])]);

    ProcessAlertEmail::dispatch($email);

    $email->refresh();
    expect($email->parsed_at)->not->toBeNull()
        ->and($email->parser)->toBe('ai')
        ->and($email->offers_found)->toBe(2)
        ->and($email->outcomes)->toMatchArray(['created' => 2, 'rejected' => 2])
        ->and($email->error)->toBeNull();

    $offers = Offer::with('source')->orderBy('id')->get();
    expect($offers)->toHaveCount(2)
        ->and($offers[0]->source->type)->toBe(SourceType::GmailOther)
        ->and($offers[0]->url)->toBe('https://emploi-demo.example/offres/8812?utm_source=alerte')
        ->and($offers[0]->canonical_url)->toBe('https://emploi-demo.example/offres/8812')
        ->and($offers[0]->excerpt)->toBe("Développeuse PHP Joomla\nOcrelune\nVilleurbanne\nCDI\nSalaire : 42 à 48 k€")
        ->and($offers[0]->verdict)->toBe(Verdict::Incomplete)
        ->and($offers[0]->alert_email_id)->toBe($email->id);

    $call = AiCall::sole();
    expect($call->purpose)->toBe(AiPurpose::AlertExtraction)
        ->and($call->alert_email_id)->toBe($email->id)
        ->and($fake->requests[0]->prompt)->toContain('Expéditeur : Alertes Emploi Démo')
        ->toContain(UNKNOWN_ALERT_TEXT);

    expect($run->fresh()->counts['sources']['gmail_other'])->toMatchArray(['received' => 2, 'new' => 2])
        ->and($run->fresh()->counts['emails'])->toMatchArray(['processed' => 1, 'unknown_format' => 0]);
});

it('gives Welcome to the Jungle e-mails their own source', function () {
    $email = unknownAlert(['sender' => 'Welcome to the Jungle <alerts@welcometothejungle.com>']);
    fakeAi([extraction([
        ['title' => 'Lead développeur Laravel', 'company' => 'Verdanix', 'location' => 'Lyon 3e', 'contract' => 'CDI', 'url' => '', 'excerpt' => ''],
    ])]);

    ProcessAlertEmail::dispatch($email);

    expect(Offer::with('source')->sole()->source->type)->toBe(SourceType::GmailWttj);
});

it('marks an e-mail without offers as read, with zero offers', function () {
    $email = unknownAlert(['subject' => 'Notre lettre d\'information']);
    fakeAi([extraction([], false)]);

    ProcessAlertEmail::dispatch($email);

    expect($email->fresh())
        ->parser->toBe('ai')
        ->offers_found->toBe(0)
        ->and(Offer::count())->toBe(0);
});

it('leaves the e-mail waiting, without error, when nothing can be sent', function () {
    $email = unknownAlert();

    ProcessAlertEmail::dispatch($email);

    expect($email->fresh())
        ->parsed_at->toBeNull()
        ->error->toBeNull()
        ->and(AiCall::count())->toBe(0);
});

it('keeps the error on the e-mail after two answers outside the schema', function () {
    $run = Run::create(['trigger' => 'manual', 'status' => 'running', 'started_at' => now()]);
    $email = unknownAlert(['run_id' => $run->id]);
    fakeAi([['offres' => []], ['offres' => []]]);

    ProcessAlertEmail::dispatch($email);

    expect($email->fresh()->parsed_at)->toBeNull()
        ->and($email->fresh()->error)->toStartWith('Repli IA en échec')
        ->and(AiCall::where('status', AiCallStatus::Invalid)->count())->toBe(2)
        ->and($run->fresh()->errors[0]['message'])->toStartWith('Repli IA en échec');
});

it('turns the HTML part into text with the address of each link, when there is no text part', function () {
    $text = AlertEmailText::fromHtml('<html><head><style>p{}</style></head><body><table><tr><td><a href="https://emploi-demo.example/offres/1">Développeuse PHP</a></td><td>Lyon</td></tr></table><p>Se désinscrire&nbsp;: <a href="mailto:stop@emploi-demo.example">ici</a></p><img src="https://pixel.example/t.gif"></body></html>');

    expect($text)->toContain('Développeuse PHP (https://emploi-demo.example/offres/1) Lyon')
        ->toContain('Se désinscrire : ici')
        ->not->toContain('mailto')
        ->not->toContain('pixel');
});
