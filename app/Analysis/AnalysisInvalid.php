<?php

namespace App\Analysis;

use RuntimeException;

/**
 * Two answers of the model in a row broke the schema or the rules of the analysis.
 */
final class AnalysisInvalid extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Deux réponses de Claude ne respectent pas le schéma ou les règles de l\'analyse : '.implode(' ; ', array_slice($errors, 0, 5)).(count($errors) > 5 ? ' ; …' : ''));
    }
}
