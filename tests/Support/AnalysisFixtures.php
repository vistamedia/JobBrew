<?php

namespace Tests\Support;

use App\Enums\OfferCompleteness;
use App\Enums\OfferTextSource;
use App\Enums\SourceType;
use App\Ingestion\IncomingOffer;
use App\Models\Offer;
use App\Models\Source;
use App\Profile\ProfileImporter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * Fictional data of the AI tests: the demonstration profile (Camille Laurent,
 * decision 0030), a full offer, and a valid answer of the model for both.
 * Nothing here comes from Emmanuel's real profile or real offers.
 */
final class AnalysisFixtures
{
    public const string OFFER_TEXT = "Verdanix édite un logiciel de gestion pour les cabinets de kinésithérapie. Au sein d'une équipe de quatre développeurs, vous ferez évoluer notre application Laravel et son back-office Filament.\n\nMissions :\n- développer de nouvelles fonctionnalités, de la base de données à l'interface ;\n- écrire les tests automatisés (Pest) ;\n- participer aux revues de code et aux démonstrations auprès de nos clients.\n\nProfil : cinq ans d'expérience au moins sur PHP et Laravel, bonne maîtrise de MySQL. Une première expérience de Filament est un plus.\n\nCDI, 45 à 52 k€ selon expérience, deux jours de télétravail par semaine, locaux à la Part-Dieu.";

    /**
     * Loads the fictional demonstration profile, as "make seed-demo" does.
     */
    public static function profile(): void
    {
        Storage::fake('local');
        app(ProfileImporter::class)->importFile(database_path('data/demo-profile.json'));
    }

    /**
     * A full offer that passes the filters, waiting for its analysis, created without going through the ingestion.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function offer(array $overrides = []): Offer
    {
        $offer = Offer::query()->create([
            'source_id' => Source::ofType(SourceType::FranceTravail)->id,
            'external_id' => 'DEMO7001',
            'title' => 'Développeur PHP Laravel (H/F)',
            'company' => 'Verdanix',
            'location' => '69 - Lyon 3e',
            'contract_type' => 'CDI',
            'remote' => '2 jours par semaine',
            'salary_text' => 'Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois',
            'salary_min' => 45000,
            'salary_max' => 52000,
            'description' => self::OFFER_TEXT,
            'published_at' => CarbonImmutable::parse('2026-12-09 08:30'),
            'completeness' => OfferCompleteness::Full,
            'analysis_status' => 'pending',
            ...$overrides,
        ]);

        $offer->texts()->create(['source' => OfferTextSource::Api, 'content' => $offer->description ?? '', 'captured_at' => now()]);

        return $offer;
    }

    /**
     * The same offer as it comes from France Travail, for the ingestion.
     */
    public static function incoming(): IncomingOffer
    {
        return new IncomingOffer(
            source: SourceType::FranceTravail,
            title: 'Développeur PHP Laravel (H/F)',
            externalId: 'DEMO7002',
            url: 'https://candidat.francetravail.fr/offres/recherche/detail/DEMO7002',
            company: 'Verdanix',
            location: '69 - Lyon 3e',
            contractType: 'CDI',
            salaryText: 'Annuel de 45000.0 Euros à 52000.0 Euros sur 12 mois',
            description: self::OFFER_TEXT,
            descriptionSource: OfferTextSource::Api,
            publishedAt: CarbonImmutable::parse('2026-12-09 08:30'),
        );
    }

    /**
     * A valid answer for the offer and the demonstration profile: S1 PHP and
     * S2 Laravel are expert, S3 MySQL and S4 Filament advanced, S5 tests advanced.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function answer(array $overrides = []): array
    {
        return array_replace([
            'requirements' => [
                ['requirement' => 'PHP et Laravel', 'quote' => 'cinq ans d\'expérience au moins sur PHP et Laravel', 'required_level' => 'advanced', 'skill' => 'S2', 'proofs' => ['S1', 'S2', 'E1.1'], 'gap' => 'none', 'comment' => 'Douze ans de PHP, Laravel en production depuis 2016.'],
                ['requirement' => 'MySQL', 'quote' => 'bonne maîtrise de MySQL', 'required_level' => 'advanced', 'skill' => 'S3', 'proofs' => ['S3'], 'gap' => 'none', 'comment' => 'Niveau avancé, requêtes optimisées.'],
                ['requirement' => 'Filament', 'quote' => 'Une première expérience de Filament est un plus', 'required_level' => 'beginner', 'skill' => 'S4', 'proofs' => ['S4'], 'gap' => 'none', 'comment' => 'Filament au niveau avancé.'],
                ['requirement' => 'Tests automatisés avec Pest', 'quote' => 'écrire les tests automatisés (Pest)', 'required_level' => 'unspecified', 'skill' => 'S5', 'proofs' => ['S5', 'E1.3'], 'gap' => 'none', 'comment' => 'Tests systématiques.'],
            ],
            'criteria' => [
                'location' => ['status' => 'ok', 'comment' => 'Lyon, dans le rayon du profil.'],
                'contract' => ['status' => 'ok', 'comment' => 'CDI, contrat préféré.'],
                'salary' => ['status' => 'ok', 'comment' => '45 à 52 k€, dans la cible.'],
                'remote' => ['status' => 'ok', 'comment' => 'Deux jours de télétravail.'],
                'role' => ['status' => 'ok', 'comment' => 'Développement Laravel, poste visé en priorité.'],
            ],
            'verdict' => 'yes',
            'verdict_reason' => 'Toutes les exigences sont couvertes au niveau demandé. Lieu, contrat, salaire et télétravail respectent les critères.',
            'score' => 88,
        ], $overrides);
    }
}
