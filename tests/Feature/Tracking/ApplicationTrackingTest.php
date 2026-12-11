<?php

use App\Dossier\ResponseDossierWriter;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\ApplicationEvent;
use App\Models\CvVersion;
use App\Models\LetterVersion;
use App\Models\ProfileSetting;
use App\Notifications\FollowUpReminder;
use App\Tracking\ApplicationRefused;
use App\Tracking\ApplicationTracker;
use App\Tracking\DemarchesExport;
use Database\Seeders\DemoSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\Support\AnalysisFixtures;
use Tests\Support\DossierFixtures;

/*
 * Follow-up of the applications (decisions 0068 to 0070): the chosen letter
 * and its final text, Emmanuel's edits, validation, sending and follow-up
 * dates, statuses and their history, CSV export of the démarches. JobBrew
 * never sends anything.
 */

describe('letters and validation', function () {
    beforeEach(function () {
        $this->travelTo(Carbon::parse('2026-12-11 08:00'));
        AnalysisFixtures::profile();
        $this->offer = DossierFixtures::analysedOffer();
        fakeAi([DossierFixtures::answer()]);
        $this->dossier = app(ResponseDossierWriter::class)->prepare($this->offer);
        $this->letters = $this->dossier->letterVersions()->get();
        $this->tracker = app(ApplicationTracker::class);
    });

    it('enters the offer in the follow-up with its first event', function () {
        $application = Application::query()->where('offer_id', $this->offer->id)->sole();

        expect($application->status)->toBe(ApplicationStatus::ToValidate)
            ->and($application->events()->pluck('status')->all())->toBe([ApplicationStatus::ToValidate]);
    });

    it('chooses one letter per offer and copies its final text into the application', function () {
        $this->tracker->chooseLetter($this->letters[0]);
        $application = $this->tracker->chooseLetter($this->letters[1]);

        expect(LetterVersion::query()->where('chosen', true)->pluck('id')->all())->toBe([$this->letters[1]->id])
            ->and($application->letter_version_id)->toBe($this->letters[1]->id)
            ->and($application->cover_letter)->toBe(DossierFixtures::LETTER_2."\n\nCamille Laurent");
    });

    it('keeps the text of Claude and copies an edit of the chosen letter into the application', function () {
        $this->tracker->chooseLetter($this->letters[0]);
        $this->tracker->editLetter($this->letters[0], "Madame, Monsieur,\r\n\r\nMa version.\r\n\r\nCamille Laurent\n");
        $letter = $this->letters[0]->refresh();

        expect($letter->body)->toBe(DossierFixtures::LETTER_1."\n\nCamille Laurent")
            ->and($letter->edited_body)->toBe("Madame, Monsieur,\n\nMa version.\n\nCamille Laurent")
            ->and($letter->isEdited())->toBeTrue()
            ->and(Application::sole()->cover_letter)->toBe($letter->edited_body);

        // Back to the text of Claude: empty, or the same text.
        $this->tracker->editLetter($letter, '');
        expect($letter->refresh()->edited_body)->toBeNull()
            ->and(Application::sole()->cover_letter)->toBe($letter->body);

        $this->tracker->editLetter($letter, $letter->body);
        expect($letter->refresh()->edited_body)->toBeNull();
    });

    it('refuses to choose or validate a letter with a forbidden term', function () {
        $this->tracker->chooseLetter($this->letters[0]);
        $this->tracker->editLetter($this->letters[0], 'Madame, Monsieur, je me permets de vous écrire, en rockstar du code.');

        expect(fn () => $this->tracker->chooseLetter($this->letters[0]->refresh()))
            ->toThrow(ApplicationRefused::class, 'La lettre contient des termes interdits du profil : « je me permets », « rockstar ». Corrigez-la d\'abord (« Modifier »).')
            ->and(fn () => $this->tracker->validate(Application::sole(), null))
            ->toThrow(ApplicationRefused::class, 'termes interdits');

        expect(Application::sole()->status)->toBe(ApplicationStatus::ToValidate);
    });

    it('creates the application when a letter is chosen for an offer without one', function () {
        ApplicationEvent::query()->delete();
        Application::query()->delete();

        $application = $this->tracker->chooseLetter($this->letters[2]);

        expect($application->status)->toBe(ApplicationStatus::ToValidate)
            ->and($application->events()->count())->toBe(1)
            ->and($application->cover_letter)->toBe($this->letters[2]->body);
    });

    it('validates with the CV version, then marks the application sent with its follow-up date', function () {
        $this->travelTo(Carbon::parse('2026-12-11 10:00'));
        $application = $this->tracker->chooseLetter($this->letters[0]);
        $cv = CvVersion::query()->where('key', 'developer')->sole();

        $this->tracker->validate($application, $cv->id);
        $this->tracker->markSent($application, Carbon::parse('2026-12-11 09:30'));
        $application->refresh();

        expect($application->status)->toBe(ApplicationStatus::Sent)
            ->and($application->cv_version_id)->toBe($cv->id)
            ->and($application->validated_at->format('Y-m-d H:i'))->toBe('2026-12-11 10:00')
            ->and($application->sent_at->format('Y-m-d H:i'))->toBe('2026-12-11 09:30')
            ->and($application->follow_up_at->toDateString())->toBe('2026-12-21')
            // History in the order of the dates given: sent at 9:30, validated at 10:00 (after the fact).
            ->and($application->events->pluck('status')->all())->toBe([ApplicationStatus::ToValidate, ApplicationStatus::Sent, ApplicationStatus::Validated]);
    });

    it('reads the follow-up delay in the profile, and lets Emmanuel change the date', function () {
        $tracking = ProfileSetting::valueOf('tracking');
        ProfileSetting::query()->where('key', 'tracking')->update(['value' => json_encode([...$tracking, 'follow_up_days' => 7])]);
        $application = Application::sole();

        $this->tracker->markSent($application, Carbon::parse('2026-12-11 18:00'));
        expect($application->refresh()->follow_up_at->toDateString())->toBe('2026-12-18');

        $this->tracker->changeStatus($application, ApplicationStatus::Sent, Carbon::parse('2026-12-12 08:00'), 'Renvoyée avec le bon CV', Carbon::parse('2026-12-30'));
        expect($application->refresh()->follow_up_at->toDateString())->toBe('2026-12-30')
            ->and(ApplicationEvent::query()->latest('id')->first()->note)->toBe('Renvoyée avec le bon CV');
    });

    it('stops the morning follow-ups once the application is followed up', function () {
        $this->travelTo(Carbon::parse('2026-12-22 09:00'));
        $application = Application::sole();
        $this->tracker->markSent($application, Carbon::parse('2026-12-11 18:00'));

        expect(app(FollowUpReminder::class)->due()->pluck('id')->all())->toBe([$application->id])
            ->and($application->refresh()->isFollowUpDue())->toBeTrue();

        $this->tracker->changeStatus($application, ApplicationStatus::FollowedUp, note: 'Relance par téléphone');

        expect(app(FollowUpReminder::class)->due())->toBeEmpty()
            ->and($application->refresh()->status)->toBe(ApplicationStatus::FollowedUp)
            ->and($application->isFollowUpDue())->toBeFalse()
            ->and(ApplicationEvent::query()->latest('id')->first()->occurred_at->format('Y-m-d H:i'))->toBe('2026-12-22 09:00');
    });
});

describe('export of the démarches', function () {
    beforeEach(function () {
        Storage::fake('local');
        $this->travelTo(Carbon::parse('2026-12-10 09:00'));
        $this->seed(DemoSeeder::class);
    });

    it('lists every step taken on a sent application, oldest first', function () {
        expect(app(DemarchesExport::class)->rows())->toBe([
            ['28/09/2026', 'Sablier Numérique', 'Développeur web PHP (H/F)', 'https://offres.example.com/france-travail/DEMO0008', 'France Travail', 'Envoyée'],
            ['09/10/2026', 'Sablier Numérique', 'Développeur web PHP (H/F)', 'https://offres.example.com/france-travail/DEMO0008', 'France Travail', 'Relancée'],
            ['16/10/2026', 'Sablier Numérique', 'Développeur web PHP (H/F)', 'https://offres.example.com/france-travail/DEMO0008', 'France Travail', 'Refus'],
            ['28/11/2026', 'Glycine Conseil', 'Chef de projet technique web', 'https://offres.example.com/glycine-conseil/chef-de-projet', 'Saisie manuelle', 'Envoyée'],
        ]);
    });

    it('keeps to the period asked', function () {
        expect(array_column(app(DemarchesExport::class)->rows(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-16')), 5))->toBe(['Relancée', 'Refus'])
            ->and(app(DemarchesExport::class)->rows(Carbon::parse('2026-12-01')))->toBe([]);
    });

    it('writes a CSV file that Excel in French opens as is', function () {
        $csv = app(DemarchesExport::class)->csv();

        expect($csv)->toStartWith("\u{FEFF}Date;Entreprise;Poste;Lien;Source;Statut\r\n")
            ->toContain("\r\n28/09/2026;\"Sablier Numérique\";\"Développeur web PHP (H/F)\";https://offres.example.com/france-travail/DEMO0008;\"France Travail\";Envoyée\r\n")
            ->toEndWith("\"Saisie manuelle\";Envoyée\r\n")
            ->and(substr_count($csv, "\r\n"))->toBe(5)
            ->and(DemarchesExport::filename())->toBe('demarches-2026-12-10.csv');
    });
});
