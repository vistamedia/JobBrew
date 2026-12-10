<?php

use App\Enums\SourceType;
use App\Ingestion\Alerts\AlertParsers;
use App\Ingestion\Alerts\FreeworkAlertParser;
use App\Ingestion\Alerts\LinkedinAlertParser;
use App\Ingestion\IncomingOffer;
use App\Ingestion\Normalization\UrlCanonicalizer;
use Tests\Support\EmlFile;

/*
 * Alert parsers, on anonymised copies of real e-mails (decision 0036).
 * Written before the parsers, as the specification asks.
 */

function parsedFixture(string $file): array
{
    $payload = EmlFile::payload(EmlFile::fixture($file));
    $parser = (new AlertParsers)->forSender($payload['sender']);

    return $parser === null ? [] : $parser->parse($payload['text'], $payload['html'], 7);
}

it('recognises the platform by the sender domain, never by the exact address', function (string $sender, ?string $parser) {
    expect((new AlertParsers)->forSender($sender)?->name())->toBe($parser);
})->with([
    ['LinkedIn Job Alerts <jobalerts-noreply@linkedin.com>', 'linkedin'],
    ['LinkedIn <jobs-listings@e.linkedin.com>', 'linkedin'],
    ['Free-Work <jobs@free-work.com>', 'freework'],
    ['contact@free-work.com', 'freework'],
    ['Welcome to the Jungle <alerts@welcometothejungle.com>', null],
    ['Faux LinkedIn <jobs@linkedin.com.example.net>', null],
    ['sans adresse', null],
]);

describe('LinkedIn', function () {
    it('extracts every job card of the alert', function () {
        $offers = parsedFixture('linkedin-job-alert.eml');

        expect($offers)->toHaveCount(6)
            ->each->toBeInstanceOf(IncomingOffer::class)
            ->and(array_map(fn (IncomingOffer $offer): string => $offer->title, $offers))->toBe([
                'Ingénieur DevOps (H/F)',
                'Développeur PHP Laravel (H/F)',
                'Développeur Joomla (H/F)',
                'Lead développeur Python (H/F)',
                'Stage développeur web (H/F/NB)',
                'Développeur Joomla (H/F)',
            ]);
    });

    it('reads the company, the place, the link and the job identifier', function () {
        $offer = parsedFixture('linkedin-job-alert.eml')[1];

        expect($offer->source)->toBe(SourceType::GmailLinkedin)
            ->and($offer->company)->toBe('Verdanix')
            ->and($offer->location)->toBe('Lyon, Auvergne-Rhône-Alpes, France')
            ->and($offer->externalId)->toBe('4100000002')
            ->and($offer->url)->toStartWith('https://www.linkedin.com/comm/jobs/view/4100000002?')
            ->and($offer->alertEmailId)->toBe(7)
            ->and($offer->description)->toBeNull();
    });

    it('keeps the card text as the excerpt, link left out', function () {
        $excerpt = parsedFixture('linkedin-job-alert.eml')[0]->excerpt;

        expect($excerpt)->toContain('Ingénieur DevOps (H/F)', 'Cobaltine', '3 school alumni', 'Apply with resume & profile')
            ->not->toContain('https://');
    });

    it('tells two offers with the same title apart by their identifier and place', function () {
        $offers = parsedFixture('linkedin-job-alert.eml');

        expect($offers[2]->externalId)->not->toBe($offers[5]->externalId)
            ->and($offers[2]->location)->toStartWith('Annecy')
            ->and($offers[5]->location)->toStartWith('Lyon');
    });

    it('finds nothing in a LinkedIn e-mail without job cards', function () {
        expect((new LinkedinAlertParser)->parse("Your job alert was deleted.\nManage your alerts: https://www.linkedin.com/comm/jobs/alerts", null))->toBe([]);
    });
});

describe('Free-Work', function () {
    it('extracts the offers of every alert of the e-mail', function () {
        $offers = parsedFixture('freework-job-alert.eml');

        expect($offers)->toHaveCount(7)
            ->and(array_map(fn (IncomingOffer $offer): string => $offer->title, $offers))->toBe([
                'Développeur PHP Symfony confirmé',
                'Développeur PHP / Laravel - API - F/H',
                'Développeur web PHP junior',
                'Développeur PHP pour applications à forte audience',
                'Développeur C++ back-office - F/H',
                'Administrateur systèmes & réseaux (H/F) - CDI',
                'Développeur PHP & automatisation n8n F/H/X - CDI 39h',
            ]);
    });

    it('splits the contracts, the salary and the place from the title', function () {
        $offers = parsedFixture('freework-job-alert.eml');

        expect($offers[0])
            ->source->toBe(SourceType::GmailFreework)
            ->contractType->toBe('Freelance, CDI')
            ->salaryText->toBe('40k-48k €')
            ->location->toBe('Grenoble, Auvergne-Rhône-Alpes')
            ->company->toBeNull()
            ->and($offers[3]->contractType)->toBe('Freelance')
            ->and($offers[3]->salaryText)->toBeNull()
            ->and($offers[5]->location)->toBe('38100, Grenoble, Auvergne-Rhône-Alpes');
    });

    it('identifies an offer by the last part of its link', function () {
        $offer = parsedFixture('freework-job-alert.eml')[1];

        expect($offer->externalId)->toBe('developpeur-php-laravel-api-f-h-demo')
            ->and($offer->url)->toBe('https://www.free-work.com/fr/tech-it/job-mission/developpeur-php-symfony-laravel-drupal/developpeur-php-laravel-api-f-h-demo?mtm_campaign=user_alert_missions');
    });

    it('keeps the alert name, the contracts and the details in the excerpt', function () {
        expect(parsedFixture('freework-job-alert.eml')[6]->excerpt)
            ->toContain('Développeur PHP & automatisation n8n F/H/X - CDI 39h', '38k-42k €', 'Annecy', 'n8n automatisation - CDI - France');
    });

    it('finds no offer in a newsletter', function () {
        expect(parsedFixture('freework-newsletter.eml'))->toBe([]);
    });

    it('reads the alert from the HTML part when there is no text part', function () {
        $payload = EmlFile::payload(EmlFile::fixture('freework-job-alert.eml'));
        $fields = fn (IncomingOffer $offer): array => [$offer->title, $offer->contractType, $offer->salaryText, $offer->location, $offer->externalId, UrlCanonicalizer::canonical($offer->url)];

        expect(array_map($fields, (new FreeworkAlertParser)->parse(null, $payload['html'])))
            ->toBe(array_map($fields, (new FreeworkAlertParser)->parse($payload['text'], null)));
    });
});

describe('real e-mails, when the private folder exists', function () {
    it('finds as many offers in the real e-mail as in its anonymised copy', function (string $real, string $copy) {
        $path = dirname(__DIR__, 2).'/fixtures/emails/private/'.$real;

        if (! is_file($path)) {
            $this->markTestSkipped('E-mails réels absents (dossier privé, ignoré par Git).');
        }

        $payload = EmlFile::payload($path);
        $parser = (new AlertParsers)->forSender($payload['sender']);

        expect(count($parser->parse($payload['text'], $payload['html'])))->toBe(count(parsedFixture($copy)));
    })->with([
        ['linkedin-1.eml', 'linkedin-job-alert.eml'],
        ['freework-jobs-1.eml', 'freework-job-alert.eml'],
        ['freework-contact-1.eml', 'freework-newsletter.eml'],
    ]);
});
