<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use InvalidArgumentException;

/**
 * Level of a master profile skill (skills.level), from the lowest to the highest.
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 * The rank lets the analysis compare a required level with the profile level (step 5).
 */
enum SkillLevel: string implements HasColor, HasLabel
{
    case Beginner = 'beginner';
    case Intermediate = 'intermediate';
    case Advanced = 'advanced';
    case Expert = 'expert';

    public function getLabel(): string
    {
        return match ($this) {
            self::Beginner => 'Débutant',
            self::Intermediate => 'Intermédiaire',
            self::Advanced => 'Avancé',
            self::Expert => 'Expert',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Beginner => 'gray',
            self::Intermediate => 'info',
            self::Advanced => 'primary',
            self::Expert => 'success',
        };
    }

    public function rank(): int
    {
        return match ($this) {
            self::Beginner => 1,
            self::Intermediate => 2,
            self::Advanced => 3,
            self::Expert => 4,
        };
    }

    /**
     * Reads a level written in French in the profile JSON ("avancé", "Expert"...).
     */
    public static function fromFrench(string $level): self
    {
        return match (mb_strtolower(trim($level))) {
            'débutant' => self::Beginner,
            'intermédiaire' => self::Intermediate,
            'avancé' => self::Advanced,
            'expert' => self::Expert,
            default => throw new InvalidArgumentException("Niveau de compétence inconnu : « {$level} »."),
        };
    }
}
