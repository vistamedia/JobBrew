<?php

namespace App\Filament\Resources\ProfileRevisions\Tables;

use App\Enums\SkillLevel;

/**
 * French labels of the attributes kept in the profile history.
 */
final class ProfileRevisionFieldLabel
{
    private const array LABELS = [
        'name' => 'Nom',
        'level' => 'Niveau',
        'proof' => 'Preuve',
        'position' => 'Ordre',
        'period' => 'Période',
        'role' => 'Poste',
        'organisation' => 'Organisation',
        'achievements' => 'Réalisations',
        'key' => 'Clé',
        'value' => 'Valeur',
        'title' => 'Titre',
        'audience' => 'Public visé',
        'file_path' => 'Fichier',
        'target_roles' => 'Postes visés',
    ];

    public static function for(string $field): string
    {
        return self::LABELS[$field] ?? $field;
    }

    /**
     * Readable text of a stored value: enum labels, lists one per line, structures as indented JSON.
     */
    public static function format(string $field, mixed $value): string
    {
        return match (true) {
            $value === null || $value === '' => '—',
            $field === 'level' && is_string($value) => SkillLevel::tryFrom($value)?->getLabel() ?? $value,
            is_array($value) && array_is_list($value) && collect($value)->every(fn (mixed $item): bool => is_scalar($item)) => '• '.implode("\n• ", $value),
            is_array($value) => json_encode($value, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            is_bool($value) => $value ? 'oui' : 'non',
            default => (string) $value,
        };
    }
}
