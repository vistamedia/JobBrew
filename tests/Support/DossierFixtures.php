<?php

namespace Tests\Support;

use App\Analysis\OfferAnalyzer;
use App\Models\Offer;

/**
 * Fictional data of the response dossier tests (decisions 0066 to 0068): a
 * valid answer of the model for the offer of AnalysisFixtures (Verdanix) and
 * the demonstration profile (Camille Laurent, signature added by JobBrew),
 * and a valid new version of a letter. Each letter has 154 to 158 words
 * without the signature: within 148 to 198. Nothing here comes from
 * Emmanuel's real profile or real offers.
 */
final class DossierFixtures
{
    public const string LETTER_1 = <<<'TXT'
        Madame, Monsieur,

        Faire évoluer votre application Laravel et son back-office Filament : c'est exactement ce que je fais depuis plusieurs années, pour des applications métier utilisées chaque jour.

        Chez Planetis Logiciels, j'ai conçu et développé un outil de planification utilisé par 300 personnes, l'une des six applications Laravel que j'ai menées en production. J'ai livré trois back-offices Filament depuis 2023, et j'ai réduit de 40 % le temps de génération des plannings en optimisant les requêtes MySQL.

        Je travaille de la base de données à l'interface, avec des tests automatisés systématiques : 85 % de couverture sur l'outil de planification. Une équipe de quatre développeurs me convient bien ; j'ai l'habitude des petites équipes où chacun relit le code des autres et présente son travail aux utilisateurs.

        Je suis disponible immédiatement et je peux commencer dès votre réponse. Je vous propose un échange, en visioconférence si vous le souhaitez, pour parler de votre application et de vos prochaines fonctionnalités.

        Bien cordialement,
        TXT;

    public const string LETTER_2 = <<<'TXT'
        Madame, Monsieur,

        Votre annonce demande d'écrire les tests automatisés avec Pest et de participer aux revues de code : la qualité fait partie du poste, et c'est ce qui me tient le plus à cœur dans mon travail.

        Sur l'outil de planification que j'ai conçu chez Planetis Logiciels, utilisé par 300 personnes, j'ai mis en place les tests automatisés et l'intégration continue, avec 85 % de couverture. J'ai aussi installé GitHub Actions dans deux équipes. Mes six applications Laravel en production ont toutes été livrées avec leurs tests.

        Je connais PHP de la version 5.6 à la version 8.5, MySQL au niveau avancé, avec des requêtes optimisées sur des tables de plusieurs millions de lignes, et Filament, que j'utilise pour mes back-offices depuis 2023.

        Je suis disponible immédiatement, je peux commencer dès votre réponse et serais heureuse d'en échanger avec vous, en visioconférence si vous le souhaitez, pour voir comment vos tests et vos revues sont organisés aujourd'hui.

        Bien cordialement,
        TXT;

    public const string LETTER_3 = <<<'TXT'
        Madame, Monsieur,

        Participer aux démonstrations auprès de vos clients, des cabinets de kinésithérapie, demande de savoir expliquer une application à ceux qui s'en servent. C'est une partie de mon métier que j'apprécie depuis mes débuts.

        En agence, j'ai développé quatre applications métier pour des clients PME et animé les ateliers de recueil des besoins avec leurs utilisateurs. Plus tôt, j'ai formé des clients à la gestion de leur contenu. Chez Planetis Logiciels, j'ai conçu un outil de planification utilisé par 300 personnes, en Laravel, avec ses tests automatisés.

        Je développe de la base de données à l'interface, en Laravel et Filament, et je sais traduire une demande d'utilisateur en fonctionnalité livrée, testée et expliquée à ceux qui la demandaient.

        Je suis disponible immédiatement et je peux commencer dès votre réponse. Je vous propose un échange, en visioconférence si vous le souhaitez, pour mieux connaître vos clients et la façon dont votre équipe travaille avec eux.

        Bien cordialement,
        TXT;

    public const string LETTER_4 = <<<'TXT'
        Madame, Monsieur,

        Verdanix édite un logiciel de gestion pour les cabinets de kinésithérapie. Faire évoluer votre application Laravel et son back-office Filament, au sein d'une équipe de quatre développeurs : votre annonce décrit le travail que je fais au quotidien.

        J'ai mené six applications Laravel en production, dont un outil de planification utilisé par 300 personnes, et livré trois back-offices Filament depuis 2023. Sur cet outil, j'ai réduit de 40 % le temps de génération des plannings et installé des tests automatisés couvrant 85 % du code.

        Je travaille de la base de données à l'interface et j'aime expliquer une application à ceux qui l'utilisent : en agence, j'animais les ateliers de recueil des besoins avec les utilisateurs de quatre applications métier.

        Je suis disponible immédiatement. Je vous propose un échange, en visioconférence si vous le souhaitez, pour parler de votre application, de vos clients et des fonctionnalités que vous préparez pour les mois qui viennent.

        Bien cordialement,
        TXT;

    /**
     * The offer of AnalysisFixtures, analysed "Oui" with its answer, entered in
     * the follow-up "À valider". Calls the fake AI client once.
     *
     * @param  array<string, mixed>  $overrides
     */
    public static function analysedOffer(array $overrides = []): Offer
    {
        fakeAi([AnalysisFixtures::answer()]);

        return app(OfferAnalyzer::class)->analyze(AnalysisFixtures::offer($overrides))->refresh();
    }

    /**
     * A valid dossier for the analysed offer: requirements R1 PHP et Laravel,
     * R2 MySQL, R3 Filament, R4 tests, all without gap.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function answer(array $overrides = []): array
    {
        return array_replace([
            'reading' => [
                'expectations' => [
                    ['expectation' => 'Faire évoluer une application Laravel et son back-office Filament.', 'kind' => 'written', 'quote' => 'vous ferez évoluer notre application Laravel et son back-office Filament'],
                    ['expectation' => 'Écrire les tests automatisés.', 'kind' => 'written', 'quote' => 'écrire les tests automatisés (Pest)'],
                    ['expectation' => 'Savoir présenter son travail aux clients, des professionnels de santé.', 'kind' => 'implied', 'quote' => ''],
                ],
                'probable_reader' => 'tech_lead',
                'reader_detail' => 'Le responsable technique de l\'équipe de quatre développeurs.',
                'what_matters' => 'Une développeuse autonome sur Laravel et Filament, qui teste son code.',
            ],
            'arguments' => [
                ['claim' => 'Six applications Laravel en production, dont un outil de planification utilisé par 300 personnes.', 'requirement' => 'R1', 'proofs' => ['S2', 'E1.1'], 'strength' => 'strong'],
                ['claim' => 'Trois back-offices Filament livrés depuis 2023.', 'requirement' => 'R3', 'proofs' => ['S4'], 'strength' => 'strong'],
                ['claim' => 'Tests automatisés à 85 % de couverture et intégration continue.', 'requirement' => 'R4', 'proofs' => ['S5', 'E1.3'], 'strength' => 'strong'],
                ['claim' => 'Requêtes optimisées sur des tables de plusieurs millions de lignes.', 'requirement' => 'R2', 'proofs' => ['S3', 'E1.2'], 'strength' => 'medium'],
            ],
            'weaknesses' => [
                ['requirement' => '', 'weakness' => 'Aucune expérience du secteur de la santé dans le profil.', 'approach' => 'avoid', 'advice' => 'Ne pas l\'aborder ; parler des utilisateurs non techniques plutôt que du secteur.'],
            ],
            'letters' => [
                self::letter(self::LETTER_1, 'Expertise Laravel et Filament', 'Responsable technique', ['A1', 'A2'], 'vous ferez évoluer notre application Laravel et son back-office Filament'),
                self::letter(self::LETTER_2, 'Qualité et tests automatisés', 'Développeur senior de l\'équipe', ['A3', 'A1'], 'écrire les tests automatisés (Pest)'),
                self::letter(self::LETTER_3, 'Relation avec les utilisateurs', 'Dirigeant', ['A1', 'A4'], 'participer aux revues de code et aux démonstrations auprès de nos clients'),
            ],
            'recommendation' => [
                'letter' => 1,
                'reason' => 'La version 1 répond aux deux technologies citées en tête de l\'offre, avec des preuves chiffrées. Le lecteur probable est technique.',
                'cv_version' => 'developer',
                'cv_reason' => 'Poste de développeuse : la version développeuse.',
            ],
        ], $overrides);
    }

    /**
     * A valid new version of a letter of the dossier above.
     *
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public static function regeneration(array $overrides = []): array
    {
        return array_replace(
            self::letter(self::LETTER_4, 'Expertise Laravel, plus directe', 'Responsable technique', ['A1', 'A2'], 'Verdanix édite un logiciel de gestion pour les cabinets de kinésithérapie.'),
            $overrides,
        );
    }

    /**
     * @param  list<string>  $arguments
     * @return array<string, mixed>
     */
    public static function letter(string $body, string $angle, string $reader, array $arguments, string $quote): array
    {
        return [
            'angle' => $angle,
            'target_reader' => $reader,
            'highlighted_arguments' => $arguments,
            'offer_quote' => $quote,
            'body' => $body,
            'pros' => ['Répond directement à l\'offre.'],
            'cons' => ['Peu de place pour le reste du profil.'],
        ];
    }
}
