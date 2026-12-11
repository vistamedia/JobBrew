<?php

namespace App\Dossier;

use RuntimeException;

/**
 * Two answers of the model in a row broke the schema or the rules of a
 * response dossier or of a letter version (decision 0066).
 */
final class DossierInvalid extends RuntimeException
{
    /**
     * @param  list<string>  $errors
     */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('Deux réponses de Claude ne respectent pas le schéma ou les règles du dossier : '.implode(' ; ', array_slice($errors, 0, 5)).(count($errors) > 5 ? ' ; …' : ''));
    }
}
