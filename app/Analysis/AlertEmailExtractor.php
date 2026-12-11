<?php

namespace App\Analysis;

use App\Ai\AiCallFailed;
use App\Ai\AiGateway;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Enums\AiPurpose;
use App\Ingestion\Alerts\AlertEmailRecorder;
use App\Ingestion\Alerts\AlertParsers;
use App\Ingestion\IncomingOffer;
use App\Ingestion\Normalization\Text;
use App\Models\AlertEmail;

/**
 * AI fallback for an alert e-mail of a platform without parser (decisions
 * 0042 and 0059): Claude lists the offers the e-mail presents, then every
 * offer is checked against the e-mail itself before it is kept. Its title must
 * be written in the e-mail and its link, when given, must appear in it
 * character for character: an offer the model would have made up is dropped
 * and counted ("rejected"). The links are kept as written, never opened.
 */
final class AlertEmailExtractor
{
    public const string PROMPT = 'alert-extraction';

    public const string PARSER = 'ai';

    public function __construct(
        private readonly AiGateway $gateway,
        private readonly AnalysisValidator $validator,
        private readonly AlertEmailRecorder $recorder,
    ) {}

    /**
     * @throws AiUnavailable when nothing can be sent for now (the e-mail stays waiting)
     * @throws AiCallFailed when Claude gives no usable answer
     * @throws AnalysisInvalid after two answers outside the schema
     */
    public function extract(AlertEmail $email): AlertEmail
    {
        $template = PromptTemplate::load(self::PROMPT);
        $text = AlertEmailText::of($email);
        $settings = AiSettings::current();
        $errors = [];

        foreach ([1, 2] as $attempt) {
            $result = $this->gateway->send(new AiRequest(
                purpose: AiPurpose::AlertExtraction,
                system: $template->render(),
                prompt: $this->emailPrompt($email, $text, $errors),
                schema: $template->schema,
                promptVersion: $template->version,
                alertEmailId: $email->id,
            ), $attempt, settings: $settings);

            $errors = $this->validator->schemaErrors($result->data, $template->schema);

            if ($errors === []) {
                [$offers, $rejected] = $this->offers($email, $result->data, $text);
                $this->recorder->record($email, $offers, self::PARSER, ['rejected' => $rejected]);

                return $email;
            }

            $this->gateway->reject($result->call, implode("\n", $errors));
        }

        throw new AnalysisInvalid($errors);
    }

    /**
     * @param  list<string>  $errors
     */
    private function emailPrompt(AlertEmail $email, string $text, array $errors): string
    {
        $lines = [
            '# E-mail à lire',
            '',
            'Expéditeur : '.$email->sender,
            'Objet : '.$email->subject,
            'Reçu le : '.$email->received_at?->format('d/m/Y H:i'),
            '',
            '## Contenu de l\'e-mail',
            '',
            $text,
        ];

        if ($errors !== []) {
            array_push($lines, '', '## Ta réponse précédente était invalide', '', 'Corrige ces points et réponds de nouveau, en entier :', ...array_map(fn (string $error): string => '- '.$error, $errors));
        }

        return implode("\n", $lines)."\n";
    }

    /**
     * Offers of the answer that can be found in the e-mail, and the number of the others.
     *
     * @param  array<string, mixed>  $data
     * @return array{0: list<IncomingOffer>, 1: int}
     */
    private function offers(AlertEmail $email, array $data, string $text): array
    {
        if ($data['is_job_alert'] !== true) {
            return [[], 0];
        }

        $source = AlertParsers::sourceTypeFor($email->sender);
        $folded = Text::fold($text."\n".AlertEmailText::fromHtml((string) $email->body_html));
        $raw = $email->body_text."\n".$email->body_html."\n".html_entity_decode((string) $email->body_html, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $offers = [];
        $rejected = 0;

        foreach ($data['offers'] as $item) {
            $title = trim($item['title']);
            $url = trim($item['url']);

            if ($title === '' || ! Text::containsPhrase($folded, $title) || ($url !== '' && ! str_contains($raw, $url))) {
                $rejected++;

                continue;
            }

            $card = array_values(array_filter(array_map('trim', [$title, $item['company'], $item['location'], $item['contract'], $item['excerpt']]), 'strlen'));

            $offers[] = new IncomingOffer(
                source: $source,
                title: $title,
                url: $url === '' ? null : $url,
                company: trim($item['company']) ?: null,
                location: trim($item['location']) ?: null,
                contractType: trim($item['contract']) ?: null,
                excerpt: implode("\n", $card),
                alertEmailId: $email->id,
            );
        }

        return [$offers, $rejected];
    }
}
