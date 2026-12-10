<?php

use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Enums\Verdict;
use App\Models\AlertEmail;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\Run;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Facades\Storage;
use Tests\Support\EmlFile;

/*
 * Ingestion API called by n8n (decisions 0037 and 0041): token, validation,
 * full retention, idempotence. The queue runs synchronously in the tests.
 */

const N8N_TOKEN = 'jeton-de-test-n8n';

beforeEach(function () {
    config(['services.n8n.api_token' => N8N_TOKEN]);
});

function franceTravailBody(): string
{
    return file_get_contents(base_path('tests/fixtures/france-travail/search-response.json'));
}

function ingestOffers(string $body, array $extra = [], ?string $token = N8N_TOKEN)
{
    return test()->withToken((string) $token)->postJson('/api/offers/ingest', ['response' => $body, ...$extra]);
}

function ingestAlert(string $fixture, array $extra = [], ?string $token = N8N_TOKEN)
{
    return test()->withToken((string) $token)->postJson('/api/alerts/ingest', [...EmlFile::payload(EmlFile::fixture($fixture)), ...$extra]);
}

describe('authentication', function () {
    it('refuses a request without the n8n token', function (?string $token) {
        ingestOffers(franceTravailBody(), token: $token)
            ->assertUnauthorized()
            ->assertJson(['message' => 'Jeton d\'accès absent ou invalide.']);

        expect(OfferPayload::count())->toBe(0);
    })->with([null, 'mauvais-jeton']);

    it('refuses everything when no token is configured', function () {
        config(['services.n8n.api_token' => '']);

        test()->postJson('/api/alerts/ingest', [])->assertUnauthorized();
        test()->withToken('')->postJson('/api/alerts/ingest', [])->assertUnauthorized();
    });
});

describe('France Travail offers', function () {
    it('stores each offer byte for byte, then processes it', function () {
        $body = franceTravailBody();

        ingestOffers($body)
            ->assertAccepted()
            ->assertExactJson(['received' => 3, 'stored' => 3, 'already_received' => 0]);

        $payloads = OfferPayload::orderBy('id')->get();

        expect($payloads)->toHaveCount(3)
            ->and($payloads->pluck('external_id')->all())->toBe(['DEMO1001', 'DEMO1002', 'DEMO1003'])
            ->and($payloads->every(fn (OfferPayload $payload): bool => str_contains($body, $payload->payload) && $payload->processed_at !== null))->toBeTrue()
            ->and($payloads[1]->payload)->toContain('à', 'https:\/\/www.partenaire.example.com');

        $offer = Offer::firstWhere('external_id', 'DEMO1002');

        expect($offer->raw_payload)->toBe($payloads[1]->payload)
            ->and($offer->title)->toBe('Lead développeur PHP (H/F)')
            ->and($offer->salary_min)->toBe(55000)
            ->and($offer->completeness)->toBe(OfferCompleteness::Full)
            ->and($offer->texts()->sole()->source)->toBe(OfferTextSource::Api);
    });

    it('creates no duplicate when the same response is ingested again', function () {
        ingestOffers(franceTravailBody())->assertAccepted();
        ingestOffers(franceTravailBody())
            ->assertAccepted()
            ->assertExactJson(['received' => 3, 'stored' => 0, 'already_received' => 3]);

        expect(OfferPayload::count())->toBe(3)
            ->and(Offer::count())->toBe(3)
            ->and(OfferText::count())->toBe(3)
            ->and(OfferSighting::count())->toBe(0);
    });

    it('keeps an updated version of a known offer as a new text, without a new offer', function () {
        ingestOffers(franceTravailBody());
        $updated = str_replace('bonne maîtrise de MySQL.', 'bonne maîtrise de MySQL et de Redis.', franceTravailBody());

        ingestOffers($updated)->assertJson(['stored' => 1, 'already_received' => 2]);

        $offer = Offer::firstWhere('external_id', 'DEMO1001');

        expect(Offer::count())->toBe(3)
            ->and($offer->texts()->count())->toBe(2)
            ->and($offer->description)->toEndWith('MySQL et de Redis.')
            ->and($offer->payloads()->count())->toBe(2)
            ->and($offer->repost_count)->toBe(0);
    });

    it('answers an empty response (no results) with nothing stored', function () {
        ingestOffers('')->assertAccepted()->assertExactJson(['received' => 0, 'stored' => 0, 'already_received' => 0]);
    });

    it('refuses a response that is not a France Travail response, and attaches the error to the run', function () {
        $run = Run::create(['trigger' => RunTrigger::Manual, 'started_at' => now(), 'status' => RunStatus::Running]);

        ingestOffers('{"message": "Quota dépassé"}', ['run_id' => $run->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('response');

        expect($run->fresh()->errors)->toHaveCount(1)
            ->and($run->fresh()->errors[0]['message'])->toContain('ni « resultats » ni offre');
    });

    it('links the payloads to the run that sent them', function () {
        $run = Run::create(['trigger' => RunTrigger::Scheduled, 'started_at' => now(), 'status' => RunStatus::Running]);

        ingestOffers(franceTravailBody(), ['run_id' => $run->id])->assertAccepted();

        expect(OfferPayload::where('run_id', $run->id)->count())->toBe(3);
    });

    it('filters a France Travail offer with the rules of the profile', function () {
        Storage::fake('local');
        $this->seed(DemoSeeder::class);
        $body = json_encode(['resultats' => [[
            'id' => 'DEMO2001', 'intitule' => 'Développeur web en alternance (H/F)', 'description' => 'Alternance d\'un an.',
            'lieuTravail' => ['libelle' => '69 - Lyon 2e', 'latitude' => 45.749, 'longitude' => 4.827],
            'entreprise' => ['nom' => 'Atelier Démo'], 'typeContrat' => 'CDD', 'alternance' => true,
        ]]], JSON_UNESCAPED_UNICODE);

        ingestOffers($body)->assertAccepted();

        expect(Offer::firstWhere('external_id', 'DEMO2001'))
            ->verdict->toBe(Verdict::No)
            ->filtered_by->toBe('contract')
            ->verdict_reason->toContain('contrat : CDD (alternance)');
    });
});

describe('alert e-mails', function () {
    it('stores the e-mail in full and extracts its offers', function () {
        $payload = EmlFile::payload(EmlFile::fixture('linkedin-job-alert.eml'));

        ingestAlert('linkedin-job-alert.eml')
            ->assertAccepted()
            ->assertJson(['stored' => true, 'already_received' => false]);

        $email = AlertEmail::sole();

        expect($email->body_html)->toBe($payload['html'])
            ->and($email->body_text)->toBe($payload['text'])
            ->and($email->headers)->toEqual($payload['headers'])
            ->and($email->sender)->toBe('LinkedIn Job Alerts <jobalerts-noreply@linkedin.com>')
            ->and($email->parser)->toBe('linkedin')
            ->and($email->offers_found)->toBe(6)
            ->and($email->parsed_at)->not->toBeNull()
            ->and(Offer::where('alert_email_id', $email->id)->count())->toBe(6)
            ->and(Offer::where('completeness', OfferCompleteness::Excerpt)->count())->toBe(6);
    });

    it('creates no duplicate when the same e-mail is ingested again', function () {
        ingestAlert('freework-job-alert.eml')->assertAccepted();
        ingestAlert('freework-job-alert.eml')
            ->assertOk()
            ->assertJson(['stored' => false, 'already_received' => true]);

        expect(AlertEmail::count())->toBe(1)
            ->and(Offer::count())->toBe(7)
            ->and(OfferSighting::count())->toBe(0);
    });

    it('marks a newsletter as parsed with zero offers, without error', function () {
        ingestAlert('freework-newsletter.eml')->assertAccepted();

        expect(AlertEmail::sole())
            ->parser->toBe('freework')
            ->offers_found->toBe(0)
            ->parsed_at->not->toBeNull()
            ->error->toBeNull()
            ->and(Offer::count())->toBe(0);
    });

    it('keeps an e-mail of an unknown platform for the AI fallback', function () {
        ingestAlert('linkedin-job-alert.eml', ['sender' => 'Welcome to the Jungle <alerts@welcometothejungle.com>'])->assertAccepted();

        expect(AlertEmail::sole())
            ->parser->toBeNull()
            ->parsed_at->toBeNull()
            ->offers_found->toBeNull()
            ->and(Offer::count())->toBe(0);
    });

    it('keeps every byte of the bodies, whitespace included', function () {
        $html = "  <p>Offre</p>\n\n".str_repeat('<!-- très long -->', 20000)."\n  ";
        $text = "  \n  Développeur PHP\n\n";

        test()->withToken(N8N_TOKEN)->postJson('/api/alerts/ingest', [
            'message_id' => 'long-1', 'sender' => 'alerts@welcometothejungle.com', 'subject' => '', 'html' => $html, 'text' => $text,
        ])->assertAccepted();

        $email = AlertEmail::sole();

        expect($email->body_html)->toBe($html)
            ->and(strlen($email->body_html))->toBe(strlen($html))
            ->and($email->body_text)->toBe($text)
            ->and($email->subject)->toBe('');
    });

    it('requires a Gmail identifier, a sender and a body', function () {
        test()->withToken(N8N_TOKEN)->postJson('/api/alerts/ingest', ['subject' => 'Sans corps'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['message_id', 'sender', 'html', 'text']);
    });
});
