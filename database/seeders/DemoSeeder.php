<?php

namespace Database\Seeders;

use App\Enums\ApplicationStatus;
use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\SightingKind;
use App\Enums\SourceType;
use App\Enums\Verdict;
use App\Models\Application;
use App\Models\CvVersion;
use App\Models\Offer;
use App\Models\OfferSighting;
use App\Models\OfferText;
use App\Models\ProfileSetting;
use App\Models\Source;
use App\Profile\ProfileImporter;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Fictional profile, companies and offers for the demonstration and the
 * screenshots ("make seed-demo", decision 0030).
 *
 * Loads only into an empty database, so it never mixes with real data.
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
            $this->seedOffers();
        });

        $this->command?->info(sprintf(
            'Démonstration chargée : profil fictif de Camille Laurent, %d offres, %d candidatures.',
            Offer::query()->count(),
            Application::query()->count(),
        ));
    }

    private function copyDemoCvFiles(): void
    {
        foreach (File::files(database_path('data/demo-cv')) as $file) {
            Storage::disk('local')->put('cv/demo/'.$file->getFilename(), $file->getContents());
        }
    }

    private function seedOffers(): void
    {
        $offers = json_decode(File::get(database_path('data/demo-offers.json')), true, flags: JSON_THROW_ON_ERROR);
        $sources = Source::query()->get()->keyBy(fn (Source $source): string => $source->type->value);

        foreach ($offers as $data) {
            $source = $sources[$data['source']];
            $publishedAt = now()->subDays($data['published_days_ago'])->setTime(8, 30);
            $firstSeenAt = now()->subDays($data['first_seen_days_ago'] ?? $data['published_days_ago'])->setTime(8, 30);
            $completeness = OfferCompleteness::from($data['completeness']);

            $offer = Offer::query()->create([
                'source_id' => $source->id,
                'external_id' => $data['external_id'],
                'url' => $data['url'],
                'canonical_url' => $data['url'],
                'fingerprint' => hash('sha256', mb_strtolower("{$data['company']}|{$data['title']}|{$data['location']}")),
                'title' => $data['title'],
                'company' => $data['company'],
                'location' => $data['location'],
                'contract_type' => $data['contract_type'],
                'remote' => $data['remote'],
                'salary_text' => $data['salary_text'],
                'salary_min' => $data['salary_min'] ?? null,
                'salary_max' => $data['salary_max'] ?? null,
                'description' => $data['text'] ?? null,
                'excerpt' => $data['excerpt'] ?? null,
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
                    'kind' => SightingKind::Repost,
                    'published_at' => now()->subDays($repost['days_ago'])->setTime(8, 30),
                    'seen_at' => now()->subDays($repost['days_ago'])->setTime(10, 30),
                ]);
            }

            if (isset($data['application'])) {
                $this->seedApplication($offer, $data['application']);
            }
        }
    }

    /**
     * @param  array{status: string, sent_days_ago?: int, notes?: string}  $data
     */
    private function seedApplication(Offer $offer, array $data): void
    {
        $status = ApplicationStatus::from($data['status']);
        $sentAt = isset($data['sent_days_ago']) ? now()->subDays($data['sent_days_ago'])->setTime(18, 0) : null;
        $followUpDays = (int) (ProfileSetting::valueOf('tracking')['follow_up_days'] ?? 10);

        Application::query()->create([
            'offer_id' => $offer->id,
            'cv_version_id' => $sentAt !== null ? CvVersion::query()->where('key', 'sme')->value('id') : null,
            'status' => $status,
            'validated_at' => $sentAt?->copy()->subHour(),
            'sent_at' => $sentAt,
            'follow_up_at' => $sentAt?->copy()->addDays($followUpDays)->startOfDay(),
            'notes' => $data['notes'] ?? null,
        ]);
    }
}
