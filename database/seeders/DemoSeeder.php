<?php

namespace Database\Seeders;

use App\Ai\AiAnswer;
use App\Ai\AiPricing;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Analysis\AlertEmailExtractor;
use App\Analysis\AnalysisValidator;
use App\Analysis\OfferAnalyzer;
use App\Analysis\ProfileDigest;
use App\Analysis\PromptTemplate;
use App\Dossier\DossierValidator;
use App\Dossier\LetterRules;
use App\Dossier\ResponseDossierWriter;
use App\Enums\AiCallStatus;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use App\Enums\AnalysisStatus;
use App\Enums\ApplicationStatus;
use App\Enums\NotificationChannel;
use App\Enums\NotificationKind;
use App\Enums\NotificationStatus;
use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\RunStatus;
use App\Enums\RunTrigger;
use App\Enums\SightingKind;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Ingestion\Geo\Communes;
use App\Ingestion\Normalization\Fingerprint;
use App\Ingestion\Normalization\Text;
use App\Ingestion\Normalization\UrlCanonicalizer;
use App\Models\AiCall;
use App\Models\AlertEmail;
use App\Models\Application;
use App\Models\CvVersion;
use App\Models\LetterVersion;
use App\Models\Offer;
use App\Models\OfferPayload;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\OutgoingNotification;
use App\Models\ResponseDossier;
use App\Models\Run;
use App\Models\SearchQuery;
use App\Models\SearchResult;
use App\Models\Setting;
use App\Models\Source;
use App\Notifications\AiLimitNotice;
use App\Notifications\FollowUpReminder;
use App\Notifications\OfferAlert;
use App\Notifications\RunSummaries;
use App\Profile\ProfileImporter;
use App\Tracking\ApplicationTracker;
use Carbon\CarbonInterface;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Fictional profile, companies, offers, alert e-mails, France Travail searches
 * and runs for the demonstration and the screenshots ("make seed-demo", decision 0030).
 *
 * Loads only into an empty database, so it never mixes with real data. The
 * analyses are written by hand and checked by the same rules as the answers of
 * Claude, with the AI calls that "gave" them; links, fingerprints and places go
 * through the same normalisation as the real offers.
 */
class DemoSeeder extends Seeder
{
    public function run(ProfileImporter $importer): void
    {
        if ($importer->hasProfile() || Offer::query()->exists()) {
            throw new RuntimeException(
                "La base contient déjà un profil ou des offres : la démonstration ne se charge que dans une base vide. Rien n'a été modifié."
            );
        }

        DB::transaction(function () use ($importer): void {
            $this->copyDemoCvFiles();
            $importer->importFile((string) config('jobbrew.profile.demo_path'));
            $this->seedOffers($this->seedAlertEmails());
            $this->seedDossiers();
            $this->seedRuns();
            $this->seedNotifications();
        });

        $this->command?->info(sprintf(
            'Démonstration chargée : profil fictif de Camille Laurent, %d offres, %d e-mails d\'alerte, %d candidatures, %d dossier de réponse, %d passages, %d notifications.',
            Offer::query()->count(),
            AlertEmail::query()->count(),
            Application::query()->count(),
            ResponseDossier::query()->count(),
            Run::query()->count(),
            OutgoingNotification::query()->count(),
        ));
    }

    /**
     * Fictional searches of the robot and four runs: failed, partial, retried, scheduled (database/data/demo-runs.json).
     */
    private function seedRuns(): void
    {
        $data = json_decode(File::get(database_path('data/demo-runs.json')), true, flags: JSON_THROW_ON_ERROR);
        $source = Source::query()->where('type', SourceType::FranceTravail)->firstOrFail();

        // The migration inserts Emmanuel's searches; the demonstration searches around Camille's places.
        SearchQuery::query()->update(['active' => false]);
        $searches = array_map(fn (array $search): SearchQuery => SearchQuery::query()->create([...$search, 'active' => true]), $data['searches']);

        $runs = [];
        $lastSuccess = null;

        foreach ($data['runs'] as $index => $item) {
            $startedAt = now()->subMinutes((int) round($item['started_hours_ago'] * 60))->startOfMinute();
            $finishedAt = $startedAt->copy()->addMinutes($item['minutes'])->addSeconds(12);

            // Fixed numbers, so the screenshots do not change from one "make docs" to the next (empty database only).
            $run = Run::query()->forceCreate([
                'id' => $index + 1,
                'trigger' => RunTrigger::from($item['trigger']),
                'n8n_execution_id' => $item['execution'],
                'retry_of_id' => isset($item['retry_of']) ? $runs[$item['retry_of']]->id : null,
                'started_at' => $startedAt,
                'finished_at' => $finishedAt,
                'status' => RunStatus::from($item['status']),
                'since' => $lastSuccess?->started_at ?? $startedAt->copy()->subDay(),
                'counts' => $item['counts'],
                'errors' => array_map(fn (array $error): array => [
                    'at' => $startedAt->copy()->addMinutes($error['minutes'])->toIso8601String(),
                    'context' => $error['context'],
                    'message' => $error['message'],
                ], $item['errors']),
            ]);

            foreach ($item['results'] ?? [] as $result) {
                SearchResult::query()->create([
                    ...$result,
                    'source_id' => $source->id,
                    'search_query_id' => $searches[0]->id,
                    'excerpt' => null,
                    'published_on' => $startedAt->copy()->startOfDay(),
                    'first_run_id' => $run->id,
                    'first_seen_at' => $startedAt,
                    'last_seen_at' => $startedAt,
                    'fetched_at' => str_starts_with($result['decision'], 'fetched') ? $startedAt : null,
                ]);
            }

            $runs[$item['key']] = $run;

            if ($run->status === RunStatus::Succeeded) {
                $lastSuccess = $run;
            }
        }
    }

    /**
     * Notification settings of Camille, and the notifications of the last day
     * (decisions 0061 to 0064), written by the same builders as the real
     * ones, already "sent": nothing leaves. A fixed ntfy topic, so the
     * screenshots do not change from one "make docs" to the next.
     */
    private function seedNotifications(): void
    {
        Setting::put(Setting::NOTIFICATION_CHANNELS, [NotificationChannel::Email->value, NotificationChannel::Ntfy->value]);
        Setting::put(Setting::NOTIFICATION_EMAIL, 'camille.laurent@example.com');
        Setting::put(Setting::NTFY_TOPIC, 'jobbrew-demo-camille-7k2m9x4q');

        $run = Run::query()->findOrFail(4);
        $offer = fn (string $title): Offer => Offer::query()->where('title', $title)->firstOrFail();
        $alertOffer = $offer('Développeur PHP Laravel (H/F)');
        $sentOffer = $offer('Chef de projet technique web');
        $ok = ['email' => ['ok' => true], 'ntfy' => ['ok' => true]];

        $notifications = [
            [NotificationKind::OfferAlert, 'offer_alert:'.$sentOffer->id, OfferAlert::message($sentOffer), $sentOffer->id, null, $sentOffer->first_seen_at->copy()->setTime(10, 41), $ok],
            [
                NotificationKind::AiLimit, 'ai_limit:daily_cap:'.now()->subDay()->format('Y-m-d'),
                AiLimitNotice::message(AiUnavailable::DAILY_CAP, 'Plafond de 40 appels à Claude par jour atteint : les analyses reprennent demain, ou dès que le plafond est relevé dans « Paramètres ».', 2, now()->subDay()),
                null, null, now()->subDay()->setTime(19, 52),
                ['email' => ['ok' => true], 'ntfy' => ['ok' => false, 'error' => 'HTTP 429 Too Many Requests : limite de publications du serveur ntfy atteinte.']],
            ],
            [NotificationKind::FollowUps, 'follow_ups:'.now()->format('Y-m-d'), FollowUpReminder::message(Application::query()->with('offer')->where('status', ApplicationStatus::Sent)->get()), null, $run->id, $run->started_at->copy()->addSeconds(2), $ok],
            [NotificationKind::OfferAlert, 'offer_alert:'.$alertOffer->id, OfferAlert::message($alertOffer), $alertOffer->id, null, $run->started_at->copy()->addMinutes(3), $ok],
            [
                NotificationKind::RunSummary, 'run_summary:'.$run->id,
                app(RunSummaries::class)->message($run, collect([$alertOffer, $offer('Développeur web PHP (H/F)'), $offer('Développeuse / Développeur Joomla')]), 0),
                null, $run->id, $run->finished_at->copy()->addMinutes(2), $ok,
            ],
        ];

        foreach ($notifications as [$kind, $key, $message, $offerId, $runId, $at, $results]) {
            $failed = array_filter($results, fn (array $result): bool => ! $result['ok']);

            OutgoingNotification::query()->create([
                'kind' => $kind,
                'dedupe_key' => $key,
                'offer_id' => $offerId,
                'run_id' => $runId,
                'title' => $message->title,
                'message' => $message->toArray(),
                'channels' => array_keys($results),
                'status' => $failed === [] ? NotificationStatus::Sent : NotificationStatus::Partial,
                'results' => $results,
                'attempts' => 1,
                'error' => $failed === [] ? null : 'ntfy : '.$failed['ntfy']['error'],
                'sent_at' => $at,
                'created_at' => $at,
                'updated_at' => $at,
            ]);
        }

        $run->update(['summarized_at' => $run->finished_at->copy()->addMinutes(2)]);
    }

    private function copyDemoCvFiles(): void
    {
        foreach (File::files(database_path('data/demo-cv')) as $file) {
            Storage::disk('local')->put('cv/demo/'.$file->getFilename(), $file->getContents());
        }
    }

    /**
     * Fictional alert e-mails, stored as n8n sends them (database/data/demo-alerts.json).
     *
     * @return array<string, int> Alert e-mail identifiers by key.
     */
    private function seedAlertEmails(): array
    {
        $emails = json_decode(File::get(database_path('data/demo-alerts.json')), true, flags: JSON_THROW_ON_ERROR);
        $ids = [];

        foreach ($emails as $data) {
            $receivedAt = now()->subDays($data['received_days_ago'])->setTime(7, 10);

            $ids[$data['key']] = AlertEmail::query()->create([
                'message_id' => $data['message_id'],
                'sender' => $data['sender'],
                'subject' => $data['subject'],
                'received_at' => $receivedAt,
                'headers' => $data['headers'],
                'body_html' => $data['html'],
                'body_text' => $data['text'],
                'parsed_at' => $data['parser'] === null ? null : $receivedAt->copy()->addMinutes(2),
                'parser' => $data['parser'],
                'offers_found' => $data['offers_found'],
            ])->id;
        }

        return $ids;
    }

    /**
     * @param  array<string, int>  $alertEmails
     */
    private function seedOffers(array $alertEmails): void
    {
        $offers = json_decode(File::get(database_path('data/demo-offers.json')), true, flags: JSON_THROW_ON_ERROR);
        $sources = Source::query()->get()->keyBy(fn (Source $source): string => $source->type->value);
        $communes = app(Communes::class);

        foreach ($offers as $index => $data) {
            $source = $sources[$data['source']];
            $publishedAt = now()->subDays($data['published_days_ago'])->setTime(8, 30);
            $firstSeenAt = now()->subDays($data['first_seen_days_ago'] ?? $data['published_days_ago'])->setTime(8, 30);
            $completeness = OfferCompleteness::from($data['completeness']);
            $commune = $communes->locate($data['location']);
            $rawPayload = $source->type === SourceType::FranceTravail ? $this->franceTravailPayload($data, $publishedAt) : null;

            // Fixed numbers, like the runs: the links of the notifications show them in the screenshots.
            $offer = Offer::query()->forceCreate([
                'id' => $index + 1,
                'source_id' => $source->id,
                'external_id' => $data['external_id'],
                'url' => $data['url'],
                'canonical_url' => UrlCanonicalizer::canonical($data['url']),
                'fingerprint' => Fingerprint::of($data['company'], $data['title'], $commune?->insee ?? Text::fold($data['location'])),
                'title' => $data['title'],
                'company' => $data['company'],
                'location' => $data['location'],
                'latitude' => $commune?->latitude,
                'longitude' => $commune?->longitude,
                'contract_type' => $data['contract_type'],
                'remote' => $data['remote'],
                'salary_text' => $data['salary_text'],
                'salary_min' => $data['salary_min'] ?? null,
                'salary_max' => $data['salary_max'] ?? null,
                'description' => $data['text'] ?? null,
                'excerpt' => $data['excerpt'] ?? null,
                'raw_payload' => $rawPayload,
                'alert_email_id' => isset($data['alert']) ? $alertEmails[$data['alert']] : null,
                'published_at' => $publishedAt,
                'fetched_at' => $publishedAt->copy()->addHours(2),
                'first_seen_at' => $firstSeenAt,
                'last_seen_at' => $publishedAt->copy()->addHours(2),
                'repost_count' => count($data['reposts'] ?? []),
                'completeness' => $completeness,
                'verdict' => Verdict::from($data['verdict']),
                'verdict_reason' => $data['verdict_reason'],
                'score' => $data['score'],
            ]);

            if ($rawPayload !== null) {
                OfferPayload::query()->create([
                    'source_id' => $source->id,
                    'external_id' => $data['external_id'],
                    'payload' => $rawPayload,
                    'payload_hash' => hash('sha256', $rawPayload),
                    'offer_id' => $offer->id,
                    'received_at' => $publishedAt->copy()->addHours(2),
                    'processed_at' => $publishedAt->copy()->addHours(2),
                ]);
            }

            if ($completeness === OfferCompleteness::Full) {
                OfferText::query()->create([
                    'offer_id' => $offer->id,
                    'source' => $source->type === SourceType::Manual ? OfferTextSource::Paste : OfferTextSource::Api,
                    'content' => $data['text'],
                    'captured_at' => $publishedAt->copy()->addHours(2),
                ]);
            }

            foreach ($data['duplicates'] ?? [] as $duplicate) {
                OfferSighting::query()->create([
                    'offer_id' => $offer->id,
                    'source_id' => $sources[$duplicate['source']]->id,
                    'external_id' => $duplicate['external_id'],
                    'url' => $duplicate['url'],
                    'canonical_url' => UrlCanonicalizer::canonical($duplicate['url']),
                    'kind' => SightingKind::Duplicate,
                    'published_at' => $publishedAt,
                    'seen_at' => now()->subDays($duplicate['days_ago'])->setTime(10, 30),
                ]);
            }

            foreach ($data['reposts'] ?? [] as $repost) {
                OfferSighting::query()->create([
                    'offer_id' => $offer->id,
                    'source_id' => $source->id,
                    'external_id' => $repost['external_id'],
                    'url' => $data['url'],
                    'canonical_url' => UrlCanonicalizer::canonical($data['url']),
                    'kind' => SightingKind::Repost,
                    'published_at' => now()->subDays($repost['days_ago'])->setTime(8, 30),
                    'seen_at' => now()->subDays($repost['days_ago'])->setTime(10, 30),
                ]);
            }

            if (isset($data['analysis'])) {
                $this->seedAnalysis($offer, $data['analysis'], $publishedAt->copy()->addHours(2)->addMinutes(4));
            }

            if (isset($data['application'])) {
                $this->seedApplication($offer, $data['application']);
            }
        }

        $this->seedAlertExtraction($alertEmails['unknown']);
    }

    /**
     * A fictional analysis, checked by the same rules as a real answer of Claude
     * (decision 0056), with the AI call that "gave" it.
     *
     * @param  array<string, mixed>  $answer
     */
    private function seedAnalysis(Offer $offer, array $answer, CarbonInterface $at): void
    {
        $template = PromptTemplate::load(OfferAnalyzer::PROMPT);
        $check = app(AnalysisValidator::class)->check($answer, $template->schema, ProfileDigest::build(), $offer->title."\n".$offer->description);

        if ($check['errors'] !== []) {
            throw new RuntimeException("Analyse de démonstration invalide pour « {$offer->title} » : ".implode(' ; ', $check['errors']));
        }

        $call = $this->seedAiCall(AiPurpose::OfferAnalysis, $template->version, $answer, $at, 5200, 1450, offerId: $offer->id);

        $offer->update([
            'analysis' => $check['analysis'],
            'analysis_status' => AnalysisStatus::Done,
            'analysis_ai_call_id' => $call->id,
            'analyzed_at' => $at,
            'ai_prompt_version' => $template->version,
        ]);
    }

    /**
     * The fictional e-mail of an unknown platform was read by the AI fallback (decision 0059).
     */
    private function seedAlertExtraction(int $alertEmailId): void
    {
        $email = AlertEmail::query()->findOrFail($alertEmailId);
        $offer = Offer::query()->where('alert_email_id', $email->id)->firstOrFail();

        $this->seedAiCall(AiPurpose::AlertExtraction, PromptTemplate::load(AlertEmailExtractor::PROMPT)->version, [
            'is_job_alert' => true,
            'offers' => [[
                'title' => $offer->title, 'company' => (string) $offer->company, 'location' => (string) $offer->location,
                'contract' => (string) $offer->contract_type, 'url' => (string) $offer->url, 'excerpt' => 'CDI, 45 à 50 k€, deux jours de télétravail.',
            ]],
        ], $email->parsed_at ?? now(), 900, 260, alertEmailId: $email->id);

        $email->update(['outcomes' => ['created' => 1]]);
    }

    /**
     * @param  array<string, mixed>  $answer
     */
    private function seedAiCall(AiPurpose $purpose, string $version, array $answer, CarbonInterface $at, int $input, int $output, ?int $offerId = null, ?int $alertEmailId = null): AiCall
    {
        $cost = AiPricing::cost(new AiAnswer($answer, '', AiSettings::DEFAULT_MODEL, $input, $output, 0, 0), AiSettings::DEFAULT_MODEL);

        $call = AiCall::query()->create([
            'purpose' => $purpose,
            'status' => AiCallStatus::Succeeded,
            'offer_id' => $offerId,
            'alert_email_id' => $alertEmailId,
            'driver' => AiDriver::ClaudeCode,
            'model' => AiSettings::DEFAULT_MODEL,
            'prompt_version' => $version,
            'effort' => AiSettings::DEFAULT_EFFORT,
            'input_tokens' => $input,
            'output_tokens' => $output,
            'cache_read_tokens' => 0,
            'cache_write_tokens' => 0,
            'cost_usd' => $cost['usd'],
            'cost_eur' => $cost['eur'],
            'duration_ms' => 38_000,
            'response' => json_encode($answer, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR),
            'finished_at' => $at->copy()->addSeconds(38),
        ]);
        $call->forceFill(['created_at' => $at])->save();

        return $call;
    }

    /**
     * A fictional France Travail payload, shaped like the API's, for the
     * "Réponse d'origine" section of the offer page.
     *
     * @param  array<string, mixed>  $data
     */
    private function franceTravailPayload(array $data, CarbonInterface $publishedAt): string
    {
        return json_encode(array_filter([
            'id' => $data['external_id'],
            'intitule' => $data['title'],
            'description' => $data['text'] ?? null,
            'dateCreation' => $publishedAt->copy()->utc()->format('Y-m-d\\TH:i:s.v\\Z'),
            'lieuTravail' => ['libelle' => $data['location']],
            'entreprise' => ['nom' => $data['company']],
            'typeContrat' => $data['contract_type'],
            'salaire' => $data['salary_text'] === null ? null : ['libelle' => $data['salary_text']],
            'origineOffre' => ['origine' => '1', 'urlOrigine' => $data['url']],
        ], fn (mixed $value): bool => $value !== null), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    /**
     * A fictional application and its dated history (decision 0069): the last
     * event gives its status, the "Validée" and "Envoyée" events its dates.
     *
     * @param  array{status: string, cv?: string, notes?: string, history: list<array{status: string, days_ago: int, time: string, note?: string}>}  $data
     */
    private function seedApplication(Offer $offer, array $data): void
    {
        $history = array_map(fn (array $event): array => [
            ...$event,
            'status' => ApplicationStatus::from($event['status']),
            'at' => now()->subDays($event['days_ago'])->setTimeFromTimeString($event['time']),
        ], $data['history']);
        $status = ApplicationStatus::from($data['status']);
        $last = $history[array_key_last($history)];

        if ($last['status'] !== $status) {
            throw new RuntimeException("Candidature de démonstration incohérente pour « {$offer->title} » : statut {$status->value}, dernier événement {$last['status']->value}.");
        }

        $dateOf = fn (ApplicationStatus $wanted): ?CarbonInterface => collect($history)->last(fn (array $event): bool => $event['status'] === $wanted)['at'] ?? null;
        $sentAt = $dateOf(ApplicationStatus::Sent);

        $application = new Application([
            'offer_id' => $offer->id,
            'cv_version_id' => isset($data['cv']) ? CvVersion::query()->where('key', $data['cv'])->value('id') : null,
            'status' => $status,
            'validated_at' => $dateOf(ApplicationStatus::Validated),
            'sent_at' => $sentAt,
            'follow_up_at' => $sentAt === null ? null : ApplicationTracker::followUpDate($sentAt),
            'notes' => $data['notes'] ?? null,
        ]);
        $application->created_at = $history[0]['at'];
        $application->updated_at = $last['at'];
        $application->save();

        foreach ($history as $event) {
            $application->events()->create(['status' => $event['status'], 'occurred_at' => $event['at'], 'note' => $event['note'] ?? null])
                ->forceFill(['created_at' => $event['at']])->save();
        }
    }

    /**
     * Fictional response dossiers (database/data/demo-dossiers.json), checked
     * by the same rules as an answer of Claude (decision 0066), with the AI
     * calls that "wrote" them, their regenerated versions and the chosen one.
     */
    private function seedDossiers(): void
    {
        $items = json_decode(File::get(database_path('data/demo-dossiers.json')), true, flags: JSON_THROW_ON_ERROR);
        $template = PromptTemplate::load(ResponseDossierWriter::PROMPT);
        $regeneration = PromptTemplate::load(ResponseDossierWriter::REGENERATION_PROMPT);
        $profile = ProfileDigest::build(forLetters: true);
        $rules = LetterRules::current();
        $cvVersions = CvVersion::query()->get()->keyBy('key');
        $validator = app(DossierValidator::class);

        foreach ($items as $item) {
            $offer = Offer::query()->where('external_id', $item['offer'])->firstOrFail();
            $offerText = $offer->title."\n".$offer->description;
            $at = now()->subDays($item['days_ago'])->setTimeFromTimeString($item['time']);
            $check = $validator->check($item['answer'], $template->schema, $profile, $offer->analysis ?? [], $offerText, $rules, $cvVersions->keys()->all());

            if ($check['errors'] !== []) {
                throw new RuntimeException("Dossier de démonstration invalide pour « {$offer->title} » : ".implode(' ; ', $check['errors']));
            }

            $data = $check['dossier'];
            $call = $this->seedAiCall(AiPurpose::ResponseDossier, $template->version, $item['answer'], $at, 9800, 4200, offerId: $offer->id);
            $dossier = new ResponseDossier([
                'offer_id' => $offer->id,
                'reading' => $data['reading'],
                'arguments' => $data['arguments'],
                'weaknesses' => $data['weaknesses'],
                'recommendation' => $data['recommendation']['reason'],
                'recommended_cv_version_id' => $cvVersions[$data['recommendation']['cv_version']]->id ?? null,
                'cv_recommendation' => $data['recommendation']['cv_reason'],
                'warnings' => $check['warnings'],
                'ai_call_id' => $call->id,
            ]);
            $dossier->created_at = $at->copy()->addSeconds(70);
            $dossier->save();

            $letters = [];

            foreach ($data['letters'] as $letter) {
                $letters[] = $this->seedLetter(['response_dossier_id' => $dossier->id, ...$letter], $dossier->created_at);
            }

            $dossier->update(['recommended_letter_version_id' => $letters[$data['recommendation']['letter'] - 1]->id]);

            foreach ($item['regenerations'] ?? [] as $asked) {
                $askedAt = now()->subDays($asked['days_ago'])->setTimeFromTimeString($asked['time']);
                $base = $letters[$asked['based_on'] - 1];
                $checked = $validator->checkRegeneration($asked['answer'], $regeneration->schema, array_column($data['arguments'], 'id'), $offerText, $rules);

                if ($checked['errors'] !== []) {
                    throw new RuntimeException("Nouvelle version de démonstration invalide pour « {$offer->title} » : ".implode(' ; ', $checked['errors']));
                }

                $regenerationCall = $this->seedAiCall(AiPurpose::LetterRegeneration, $regeneration->version, $asked['answer'], $askedAt, 7600, 1100, offerId: $offer->id);
                $letters[] = $this->seedLetter([
                    'response_dossier_id' => $dossier->id,
                    ...$checked['letter'],
                    'instruction' => $asked['instruction'],
                    'based_on_id' => $base->id,
                    'ai_call_id' => $regenerationCall->id,
                ], $askedAt->copy()->addSeconds(40));
            }

            if (isset($item['chosen'])) {
                app(ApplicationTracker::class)->chooseLetter($letters[$item['chosen'] - 1]);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function seedLetter(array $attributes, CarbonInterface $at): LetterVersion
    {
        $letter = new LetterVersion($attributes);
        $letter->created_at = $at;
        $letter->updated_at = $at;
        $letter->save();

        return $letter;
    }
}
