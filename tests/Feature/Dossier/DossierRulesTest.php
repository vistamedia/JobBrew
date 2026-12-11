<?php

use App\Analysis\ProfileDigest;
use App\Analysis\PromptTemplate;
use App\Dossier\DossierValidator;
use App\Dossier\ForbiddenTerms;
use App\Dossier\LetterRules;
use App\Dossier\LetterText;
use App\Dossier\ResponseDossierWriter;
use App\Models\ProfileSetting;
use Tests\Support\AnalysisFixtures;
use Tests\Support\DossierFixtures;

/*
 * Rules of the response dossier that JobBrew checks itself (decisions 0066
 * and 0068), on the demonstration profile: arguments, weaknesses, letters,
 * length, recommendation; word count; signature; forbidden terms.
 */

beforeEach(function () {
    AnalysisFixtures::profile();
});

/**
 * Checks an answer against the analysis of the fixtures, or the given one.
 *
 * @param  array<string, mixed>  $answer
 * @param  array<string, mixed>|null  $analysis
 * @return array{errors: list<string>, warnings: list<string>, dossier: array<string, mixed>}
 */
function checkDossierAnswer(array $answer, ?array $analysis = null): array
{
    $analysis ??= ['requirements' => AnalysisFixtures::answer()['requirements']];

    return app(DossierValidator::class)->check(
        $answer,
        PromptTemplate::load(ResponseDossierWriter::PROMPT)->schema,
        ProfileDigest::build(forLetters: true),
        $analysis,
        AnalysisFixtures::OFFER_TEXT,
        LetterRules::current(),
        ['developer', 'sme', 'ats'],
    );
}

it('accepts the answer of the fixtures', function () {
    $check = checkDossierAnswer(DossierFixtures::answer());

    expect($check['errors'])->toBe([])
        ->and($check['warnings'])->toBe([])
        ->and($check['dossier']['letters'][0]['body'])->toEndWith("\n\nCamille Laurent")
        ->and($check['dossier']['recommendation']['cv_version'])->toBe('developer');
});

it('refuses what breaks a rule of the dossier', function (Closure $change, string $error) {
    $answer = DossierFixtures::answer();
    $change($answer);

    expect(implode("\n", checkDossierAnswer($answer)['errors']))->toContain($error);
})->with([
    'too few arguments' => [fn (array &$a) => $a['arguments'] = array_slice($a['arguments'], 0, 3), 'arguments : 3 arguments ; il en faut de 4 à 6.'],
    'too many arguments' => [fn (array &$a) => $a['arguments'] = [...$a['arguments'], ...array_slice($a['arguments'], 0, 3)], 'arguments : 7 arguments ; il en faut de 4 à 6.'],
    'argument on no requirement' => [fn (array &$a) => $a['arguments'][1]['requirement'] = 'R9', 'arguments[1] (A2) : requirement « R9 » n\'est pas une exigence de l\'analyse (R1, R2, R3, R4).'],
    'proof that does not exist' => [fn (array &$a) => $a['arguments'][0]['proofs'] = ['E9.9'], 'arguments[0] (A1) : la preuve « E9.9 » n\'existe pas dans le profil.'],
    'skill not claimed as a proof' => [fn (array &$a) => $a['arguments'][0]['proofs'] = ['X1'], '« X1 » est une compétence non revendiquée, jamais une preuve.'],
    'argument without proof' => [fn (array &$a) => $a['arguments'][0]['proofs'] = [], 'arguments[0] (A1) : aucune preuve valable'],
    'one letter' => [fn (array &$a) => $a['letters'] = array_slice($a['letters'], 0, 1), 'letters : 1 lettre ; il en faut 2 ou 3.'],
    'four letters' => [fn (array &$a) => $a['letters'][] = $a['letters'][0], 'letters : 4 lettres ; il en faut 2 ou 3.'],
    'same angle' => [fn (array &$a) => $a['letters'][1]['angle'] = 'expertise laravel et FILAMENT', 'letters[1] (version 2) : même angle que la version 1'],
    'letter too short' => [fn (array &$a) => $a['letters'][0]['body'] = 'Madame, Monsieur, je suis disponible.', 'letters[0] (version 1) : 5 mots sans la signature (7 avec) ; il en faut de 148 à 198'],
    'unknown argument' => [fn (array &$a) => $a['letters'][0]['highlighted_arguments'] = ['A7'], 'letters[0] (version 1) : l\'argument « A7 » n\'existe pas (A1, A2, A3, A4).'],
    'no argument put forward' => [fn (array &$a) => $a['letters'][0]['highlighted_arguments'] = [], 'highlighted_arguments vide'],
    'no drawback' => [fn (array &$a) => $a['letters'][2]['cons'] = [' '], 'letters[2] (version 3) : au moins un avantage (pros) et un inconvénient (cons).'],
    'no reader' => [fn (array &$a) => $a['letters'][2]['target_reader'] = '', 'letters[2] (version 3) : target_reader vide.'],
    'recommended letter out of range' => [fn (array &$a) => $a['recommendation']['letter'] = 4, 'recommendation.letter : 4 ; doit désigner une des 3 versions (1 à 3).'],
    'unknown CV version' => [fn (array &$a) => $a['recommendation']['cv_version'] = 'designer', 'recommendation.cv_version : « designer » n\'est pas une version du CV du profil (developer, sme, ats).'],
    'schema' => [fn (array &$a) => $a['arguments'][0]['strength'] = 'huge', 'arguments/0/strength'],
]);

it('wants a weakness for every requirement with a gap', function () {
    $analysis = ['requirements' => AnalysisFixtures::answer()['requirements']];
    $analysis['requirements'][1]['gap'] = 'minor';
    $analysis['requirements'][3]['gap'] = 'major';
    $answer = DossierFixtures::answer();
    $answer['weaknesses'][] = ['requirement' => 'R2', 'weakness' => 'MySQL un cran en dessous.', 'approach' => 'address', 'advice' => 'Citer l\'optimisation des requêtes.'];

    $check = checkDossierAnswer($answer, $analysis);

    expect($check['errors'])->toBe(['weaknesses : l\'exigence R4 « Tests automatisés avec Pest » a un écart dans l\'analyse et n\'a pas de point faible.'])
        ->and($check['dossier']['weaknesses'][1])->toMatchArray(['requirement' => 'R2', 'requirement_label' => 'MySQL', 'gap' => 'minor']);
});

it('drops a quote that is not in the offer, with a warning', function () {
    $answer = DossierFixtures::answer();
    $answer['reading']['expectations'][0]['quote'] = 'Rejoignez une licorne en hypercroissance';
    $answer['letters'][1]['offer_quote'] = 'Une phrase absente de l\'offre';

    $check = checkDossierAnswer($answer);

    expect($check['errors'])->toBe([])
        ->and($check['warnings'])->toBe([
            'Citation introuvable dans l\'offre, retirée : « Rejoignez une licorne en hypercroissance ».',
            'Citation introuvable dans l\'offre, retirée : « Une phrase absente de l\'offre ».',
        ])
        ->and($check['dossier']['reading']['expectations'][0]['quote'])->toBe('')
        ->and($check['dossier']['letters'][1]['offer_quote'])->toBeNull();
});

it('counts the words of a letter like a word processor', function () {
    expect(LetterText::words("Madame, Monsieur,\n\nl'offre — c'est-à-dire 85 % du code : PHP 8.5."))->toBe(9)
        ->and(LetterText::words('  '))->toBe(0)
        ->and(LetterText::words('Bien cordialement,'))->toBe(2);
});

it('reads the length and the signature of the letters in the profile', function () {
    $rules = LetterRules::current();

    expect([$rules->minWords, $rules->maxWords, $rules->signature])->toBe([150, 200, 'Camille Laurent'])
        ->and([$rules->bodyMinWords(), $rules->bodyMaxWords()])->toBe([148, 198])
        ->and($rules->sign("Madame, Monsieur,\r\n\r\nBien cordialement,\n\n"))->toBe("Madame, Monsieur,\n\nBien cordialement,\n\nCamille Laurent");

    // Without a signature in the writing rules, the name of the identity; without a length, 150 to 200.
    ProfileSetting::query()->where('key', 'writing_rules')->update(['value' => json_encode(['letter' => ['tone' => 'sobre']])]);

    expect(LetterRules::current())->toEqual(new LetterRules(150, 200, 'Camille Laurent'));
});

it('finds the forbidden terms of the profile without case or accents, as whole words', function () {
    $terms = ForbiddenTerms::current();

    expect($terms->terms)->toBe(['passionnée', 'dynamique et motivée', 'je me permets', 'Client Confidentiel SA', 'rockstar'])
        ->and($terms->find('Je reste PASSIONNEE par le code, et je me permets de vous écrire.'))->toBe(['passionnée', 'je me permets'])
        ->and($terms->find('Un projet passionnant pour client confidentiel sa.'))->toBe(['Client Confidentiel SA'])
        ->and($terms->find('Une rockstarisation du code.'))->toBe([])
        ->and($terms->find(null))->toBe([]);
});
