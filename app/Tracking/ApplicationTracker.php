<?php

namespace App\Tracking;

use App\Dossier\ForbiddenTerms;
use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\LetterVersion;
use App\Models\ProfileSetting;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

/**
 * Every change of an application goes through here (decisions 0068 and 0069):
 * the chosen letter and its final text, the validation, the sending date and
 * the follow-up date, any other status; each status change is kept in
 * application_events with its date. JobBrew never sends anything: "Marquer
 * envoyée" records that Emmanuel sent it himself.
 */
final class ApplicationTracker
{
    /** Days between the sending and the follow-up when the profile says nothing (specification). */
    public const int DEFAULT_FOLLOW_UP_DAYS = 10;

    /**
     * Days between the sending and the follow-up: tracking.follow_up_days of the profile.
     */
    public static function followUpDays(): int
    {
        $days = ((array) ProfileSetting::valueOf('tracking', []))['follow_up_days'] ?? null;

        return is_numeric($days) && (int) $days > 0 ? (int) $days : self::DEFAULT_FOLLOW_UP_DAYS;
    }

    public static function followUpDate(CarbonInterface $sentAt): CarbonInterface
    {
        return $sentAt->copy()->startOfDay()->addDays(self::followUpDays());
    }

    /**
     * Chooses a letter version: the only chosen one of the offer, its final
     * text copied into the application, created "À valider" if needed.
     *
     * @throws ApplicationRefused when the letter contains a forbidden term
     */
    public function chooseLetter(LetterVersion $letter): Application
    {
        $terms = ForbiddenTerms::current()->find($letter->finalText());

        if ($terms !== []) {
            throw new ApplicationRefused(self::forbiddenMessage($terms));
        }

        $offer = $letter->responseDossier()->with('offer')->firstOrFail()->offer;

        return DB::transaction(function () use ($letter, $offer): Application {
            LetterVersion::query()
                ->whereIn('response_dossier_id', $offer->responseDossiers()->select('id'))
                ->whereKeyNot($letter->id)
                ->update(['chosen' => false]);
            $letter->update(['chosen' => true]);

            $application = Application::openFor($offer);
            $application->update(['letter_version_id' => $letter->id, 'cover_letter' => $letter->finalText()]);

            return $application;
        });
    }

    /**
     * Saves Emmanuel's version of a letter; Claude's text never changes. The
     * same text as Claude's, or an empty one, goes back to Claude's text. A
     * chosen letter is copied again into its application.
     */
    public function editLetter(LetterVersion $letter, ?string $text): void
    {
        $text = str_replace("\r\n", "\n", trim((string) $text));
        $edited = $text === '' || $text === trim($letter->body) ? null : $text;

        DB::transaction(function () use ($letter, $edited): void {
            $letter->update(['edited_body' => $edited]);

            if ($letter->chosen) {
                Application::query()->where('letter_version_id', $letter->id)->update(['cover_letter' => $letter->finalText()]);
            }
        });
    }

    /**
     * "Valider": Emmanuel approves the application, with the CV version he will send.
     *
     * @throws ApplicationRefused when the chosen letter contains a forbidden term
     */
    public function validate(Application $application, ?int $cvVersionId, ?CarbonInterface $at = null): void
    {
        $letter = $application->letterVersion()->first();
        $terms = $letter === null ? [] : ForbiddenTerms::current()->find($letter->finalText());

        if ($terms !== []) {
            throw new ApplicationRefused(self::forbiddenMessage($terms));
        }

        $at ??= now();

        DB::transaction(function () use ($application, $cvVersionId, $at): void {
            $application->update(['cv_version_id' => $cvVersionId, 'validated_at' => $at]);
            $this->record($application, ApplicationStatus::Validated, $at);
        });
    }

    /**
     * "Marquer envoyée": the date Emmanuel sent it himself, and the follow-up
     * date (sent date plus the days of the profile, unless given).
     */
    public function markSent(Application $application, CarbonInterface $sentAt, ?CarbonInterface $followUpAt = null, ?string $note = null): void
    {
        DB::transaction(function () use ($application, $sentAt, $followUpAt, $note): void {
            $application->update([
                'sent_at' => $sentAt,
                'follow_up_at' => ($followUpAt ?? self::followUpDate($sentAt))->toDateString(),
            ]);
            $this->record($application, ApplicationStatus::Sent, $sentAt, $note);
        });
    }

    /**
     * Any status, at a given date; "Envoyée" and "Validée" also set their dates.
     */
    public function changeStatus(Application $application, ApplicationStatus $status, ?CarbonInterface $at = null, ?string $note = null, ?CarbonInterface $followUpAt = null): void
    {
        $at ??= now();

        match ($status) {
            ApplicationStatus::Sent => $this->markSent($application, $at, $followUpAt, $note),
            ApplicationStatus::Validated => DB::transaction(function () use ($application, $at, $note): void {
                $application->update(['validated_at' => $at]);
                $this->record($application, ApplicationStatus::Validated, $at, $note);
            }),
            default => DB::transaction(fn () => $this->record($application, $status, $at, $note)),
        };
    }

    public function saveNotes(Application $application, ?string $notes): void
    {
        $application->update(['notes' => filled($notes) ? trim((string) $notes) : null]);
    }

    /**
     * @param  list<string>  $terms
     */
    public static function forbiddenMessage(array $terms): string
    {
        return 'La lettre contient '.(count($terms) > 1 ? 'des termes interdits' : 'un terme interdit').' du profil : « '.implode(' », « ', $terms).' ». Corrigez-la d\'abord (« Modifier »).';
    }

    private function record(Application $application, ApplicationStatus $status, CarbonInterface $at, ?string $note = null): void
    {
        if ($application->status !== $status) {
            $application->update(['status' => $status]);
        }

        $application->events()->create([
            'status' => $status,
            'occurred_at' => $at,
            'note' => filled($note) ? trim((string) $note) : null,
        ]);
    }
}
