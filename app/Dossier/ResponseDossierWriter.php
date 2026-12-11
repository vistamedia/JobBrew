<?php

namespace App\Dossier;

use App\Ai\AiCallFailed;
use App\Ai\AiGateway;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Analysis\ProfileDigest;
use App\Analysis\PromptTemplate;
use App\Enums\AiPurpose;
use App\Models\CvVersion;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\ResponseDossier;
use Illuminate\Support\Facades\DB;

/**
 * Prepares the response dossier of an offer, and new letter versions asked
 * with an instruction, with Claude, from the master profile read in the
 * database (specification, "Dossier de réponse"; decisions 0066 to 0068).
 *
 * An invalid answer gets one more attempt, told what was wrong; a second one
 * fails. A new dossier never replaces an earlier one; a new version never
 * replaces the one it comes from. Each request is sent again even if an
 * identical one was answered: asking again means wanting something else.
 */
final class ResponseDossierWriter
{
    public const string PROMPT = 'response-dossier';

    public const string REGENERATION_PROMPT = 'letter-regeneration';

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly DossierValidator $validator,
    ) {}

    /**
     * @throws AiUnavailable when nothing can be sent for now
     * @throws AiCallFailed when Claude gives no usable answer
     * @throws DossierInvalid after two invalid answers
     */
    public function prepare(Offer $offer): ResponseDossier
    {
        $settings = AiSettings::current();
        $template = PromptTemplate::load(self::PROMPT);
        $profile = ProfileDigest::build(forLetters: true);
        $rules = LetterRules::current();
        $cvVersions = CvVersion::query()->orderBy('id')->get()->keyBy('key');
        $system = self::system($template, $profile, $rules);
        $errors = [];

        foreach ([1, 2] as $attempt) {
            $request = new AiRequest(
                purpose: AiPurpose::ResponseDossier,
                system: $system,
                prompt: DossierPrompt::forDossier($offer, $errors),
                schema: $template->schema,
                promptVersion: $template->version,
                offerId: $offer->id,
            );

            $result = $this->gateway->send($request, $attempt, reuse: false, settings: $settings);
            $check = $this->validator->check($result->data, $template->schema, $profile, $offer->analysis ?? [], $offer->title."\n".$offer->description, $rules, $cvVersions->keys()->all());

            if ($check['errors'] === []) {
                return $this->saveDossier($offer, $check['dossier'], $check['warnings'], $result->call->id, $cvVersions->all());
            }

            $errors = $check['errors'];
            $this->gateway->reject($result->call, implode("\n", $errors));
        }

        throw new DossierInvalid($errors);
    }

    /**
     * A new version of a letter, written by Claude with Emmanuel's instruction
     * ("plus court", "insiste sur la relation client"), from the text he sees.
     *
     * @throws AiUnavailable
     * @throws AiCallFailed
     * @throws DossierInvalid
     */
    public function regenerate(LetterVersion $base, string $instruction): LetterVersion
    {
        $dossier = $base->responseDossier()->with('offer')->firstOrFail();
        $offer = $dossier->offer;
        $settings = AiSettings::current();
        $template = PromptTemplate::load(self::REGENERATION_PROMPT);
        $rules = LetterRules::current();
        $system = self::system($template, ProfileDigest::build(forLetters: true), $rules);
        $argumentIds = array_column($dossier->arguments ?? [], 'id');
        $errors = [];

        foreach ([1, 2] as $attempt) {
            $request = new AiRequest(
                purpose: AiPurpose::LetterRegeneration,
                system: $system,
                prompt: DossierPrompt::forRegeneration($offer, $dossier, $base, $instruction, $errors),
                schema: $template->schema,
                promptVersion: $template->version,
                offerId: $offer->id,
            );

            $result = $this->gateway->send($request, $attempt, reuse: false, settings: $settings);
            $check = $this->validator->checkRegeneration($result->data, $template->schema, $argumentIds, $offer->title."\n".$offer->description, $rules);

            if ($check['errors'] === []) {
                return LetterVersion::query()->create([
                    ...$check['letter'],
                    'response_dossier_id' => $dossier->id,
                    'instruction' => trim($instruction),
                    'based_on_id' => $base->id,
                    'ai_call_id' => $result->call->id,
                ]);
            }

            $errors = $check['errors'];
            $this->gateway->reject($result->call, implode("\n", $errors));
        }

        throw new DossierInvalid($errors);
    }

    private static function system(PromptTemplate $template, ProfileDigest $profile, LetterRules $rules): string
    {
        return $template->render([
            'profile' => $profile->text,
            'min_words' => (string) $rules->bodyMinWords(),
            'max_words' => (string) $rules->bodyMaxWords(),
        ]);
    }

    /**
     * @param  array<string, mixed>  $dossier  Checked by DossierValidator.
     * @param  list<string>  $warnings
     * @param  array<string, CvVersion>  $cvVersions  By key.
     */
    private function saveDossier(Offer $offer, array $dossier, array $warnings, int $callId, array $cvVersions): ResponseDossier
    {
        return DB::transaction(function () use ($offer, $dossier, $warnings, $callId, $cvVersions): ResponseDossier {
            $recommendation = $dossier['recommendation'];
            $cv = $recommendation['cv_version'] === null ? null : ($cvVersions[$recommendation['cv_version']] ?? null);

            $record = ResponseDossier::query()->create([
                'offer_id' => $offer->id,
                'reading' => $dossier['reading'],
                'arguments' => $dossier['arguments'],
                'weaknesses' => $dossier['weaknesses'],
                'recommendation' => $recommendation['reason'],
                'recommended_cv_version_id' => $cv?->id,
                'cv_recommendation' => $recommendation['cv_reason'] === '' ? null : $recommendation['cv_reason'],
                'warnings' => $warnings,
                'ai_call_id' => $callId,
            ]);

            $letters = [];

            foreach ($dossier['letters'] as $letter) {
                $letters[] = $record->letterVersions()->create($letter);
            }

            $record->update(['recommended_letter_version_id' => $letters[$recommendation['letter'] - 1]->id]);

            return $record;
        });
    }
}
