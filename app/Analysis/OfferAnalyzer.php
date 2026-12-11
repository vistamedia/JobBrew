<?php

namespace App\Analysis;

use App\Ai\AiCallFailed;
use App\Ai\AiGateway;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Enums\AiPurpose;
use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\Verdict;
use App\Models\Application;
use App\Models\Offer;
use Illuminate\Support\Facades\DB;

/**
 * Analyses a full offer with Claude, from the master profile read in the
 * database (specification, "Analyse d'une offre"; decision 0056):
 * requirements with the required level, the profile level, proofs and gaps;
 * criteria; verdict, two-sentence reason, score.
 *
 * An invalid answer gets one more attempt, told what was wrong; a second one
 * makes the analysis fail ("Analyse en échec"). "Oui" and "Peut-être" offers
 * enter the follow-up with the status "À valider".
 */
final class OfferAnalyzer
{
    public const string PROMPT = 'offer-analysis';

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly AnalysisValidator $validator,
    ) {}

    /**
     * @param  bool  $force  Sends the request again even if an identical one was already answered ("Relancer l'analyse").
     *
     * @throws AiUnavailable when nothing can be sent for now (the offer stays pending)
     * @throws AiCallFailed when Claude gives no usable answer
     * @throws AnalysisInvalid after two invalid answers
     */
    public function analyze(Offer $offer, bool $force = false): Offer
    {
        $settings = AiSettings::current();
        $template = PromptTemplate::load(self::PROMPT);
        $profile = ProfileDigest::build();
        $system = $template->render(['profile' => $profile->text]);
        $text = (string) $offer->description;
        $errors = [];

        foreach ([1, 2] as $attempt) {
            $request = new AiRequest(
                purpose: AiPurpose::OfferAnalysis,
                system: $system,
                prompt: $this->offerPrompt($offer, $errors),
                schema: $template->schema,
                promptVersion: $template->version,
                offerId: $offer->id,
            );

            $result = $this->gateway->send($request, $attempt, reuse: ! $force, settings: $settings);
            $check = $this->validator->check($result->data, $template->schema, $profile, $offer->title."\n".$text);

            if ($check['errors'] === []) {
                return $this->save($offer, $check['analysis'], $result->call->id, $template->version);
            }

            $errors = $check['errors'];
            $this->gateway->reject($result->call, implode("\n", $errors));
        }

        throw new AnalysisInvalid($errors);
    }

    /**
     * The user message: the offer as received, its full text untouched, and the
     * errors of the previous answer on a second attempt.
     *
     * @param  list<string>  $errors
     */
    public function offerPrompt(Offer $offer, array $errors = []): string
    {
        $facts = array_filter([
            'Intitulé' => $offer->title,
            'Entreprise' => $offer->company,
            'Lieu' => $offer->location,
            'Contrat' => $offer->contract_type,
            'Télétravail' => $offer->remote,
            'Salaire' => $offer->salary_text,
            'Publiée le' => $offer->published_at?->format('d/m/Y'),
        ], fn (?string $value): bool => filled($value));

        $lines = ['# Offre à analyser', ''];

        foreach ($facts as $label => $value) {
            $lines[] = "{$label} : {$value}";
        }

        $lines[] = '';
        $lines[] = '## Texte intégral de l\'offre';
        $lines[] = '';
        $lines[] = (string) $offer->description;

        if ($errors !== []) {
            $lines[] = '';
            $lines[] = '## Ta réponse précédente était invalide';
            $lines[] = '';
            $lines[] = 'Corrige ces points et réponds de nouveau, en entier :';

            foreach ($errors as $error) {
                $lines[] = '- '.$error;
            }
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  array<string, mixed>  $analysis
     */
    private function save(Offer $offer, array $analysis, int $callId, string $version): Offer
    {
        $verdict = Verdict::from($analysis['verdict']);

        DB::transaction(function () use ($offer, $analysis, $callId, $version, $verdict): void {
            $offer->update([
                'verdict' => $verdict,
                'verdict_reason' => $analysis['verdict_reason'],
                'score' => $analysis['score'],
                'analysis' => $analysis,
                'ai_prompt_version' => $version,
                'analysis_status' => AnalysisStatus::Done,
                'analysis_error' => null,
                'analysis_ai_call_id' => $callId,
                'analyzed_at' => now(),
            ]);

            if (in_array($verdict, [Verdict::Yes, Verdict::Maybe], true)) {
                Application::query()->firstOrCreate(['offer_id' => $offer->id], ['status' => ApplicationStatus::ToValidate]);
            }
        });

        return $offer;
    }
}
