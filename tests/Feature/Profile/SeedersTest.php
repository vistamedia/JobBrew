<?php

use App\Enums\ApplicationStatus;
use App\Enums\SightingKind;
use App\Enums\Verdict;
use App\Models\AiCall;
use App\Models\AlertEmail;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\ResponseDossier;
use App\Models\Skill;
use App\Profile\ProfileImportException;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\DemoSeeder;
use Database\Seeders\ProfileSeeder;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    Storage::fake('local');
});

it('loads the profile file once with ProfileSeeder', function () {
    config(['jobbrew.profile.path' => database_path('data/demo-profile.json')]);

    $this->seed(ProfileSeeder::class);
    Skill::first()->update(['level' => 'beginner']);
    $this->seed(ProfileSeeder::class);

    expect(Skill::count())->toBe(12)
        ->and(Skill::first()->level->value)->toBe('beginner');
});

it('stops when the private profile file is missing', function () {
    config(['jobbrew.profile.path' => '/nowhere/profile.json']);

    expect(fn () => $this->seed(ProfileSeeder::class))->toThrow(ProfileImportException::class);
});

it('loads the fictional demonstration into an empty database', function () {
    $this->seed(DemoSeeder::class);

    expect(Skill::count())->toBe(12)
        ->and(Offer::count())->toBe(9)
        ->and(Offer::where('verdict', Verdict::Yes)->count())->toBe(2)
        ->and(Offer::where('verdict', Verdict::Incomplete)->count())->toBe(3)
        ->and(Offer::where('analysis_status', 'done')->count())->toBe(4)
        ->and(AiCall::count())->toBe(7)
        ->and(OfferText::count())->toBe(6)
        ->and(OfferSighting::where('kind', SightingKind::Repost)->count())->toBe(3)
        ->and(OfferSighting::where('kind', SightingKind::Duplicate)->count())->toBe(1)
        ->and(Application::count())->toBe(4)
        ->and(ApplicationEvent::count())->toBe(10)
        ->and(ResponseDossier::count())->toBe(1)
        ->and(LetterVersion::count())->toBe(4)
        ->and(AlertEmail::count())->toBe(3)
        ->and(AlertEmail::whereNull('parsed_at')->count())->toBe(0)
        ->and(AlertEmail::where('parser', 'ai')->count())->toBe(1)
        ->and(OfferPayload::count())->toBe(5)
        ->and(Offer::whereNotNull('raw_payload')->count())->toBe(5)
        ->and(Offer::whereNotNull('alert_email_id')->count())->toBe(4)
        ->and(Storage::disk('local')->allFiles('cv/demo'))->toHaveCount(3);

    $sent = Application::where('status', ApplicationStatus::Sent)->sole();

    expect($sent->follow_up_at->toDateString())->toBe($sent->sent_at->addDays(10)->toDateString())
        ->and($sent->events->pluck('status')->all())->toBe([ApplicationStatus::ToValidate, ApplicationStatus::Validated, ApplicationStatus::Sent]);

    // The dossier of the demonstration: the second version is chosen and copied into its application.
    $chosen = LetterVersion::where('chosen', true)->sole();
    $application = Application::where('letter_version_id', $chosen->id)->sole();

    expect($application->cover_letter)->toBe($chosen->body)
        ->and($chosen->body)->toEndWith("\n\nCamille Laurent")
        ->and(LetterVersion::whereNotNull('based_on_id')->sole()->instruction)->toBe('Insiste sur les revues de code');
});

it('never mixes the demonstration with existing data', function () {
    Skill::factory()->create();

    expect(fn () => $this->seed(DemoSeeder::class))->toThrow(RuntimeException::class, 'base vide');

    expect(Offer::count())->toBe(0);
});

it('does nothing when no seeder is named', function () {
    $this->seed(DatabaseSeeder::class);

    expect(Skill::count())->toBe(0)
        ->and(Offer::count())->toBe(0);
});
