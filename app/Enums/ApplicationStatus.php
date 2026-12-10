<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status of an application (applications.status), as listed in the specification.
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum ApplicationStatus: string implements HasColor, HasLabel
{
    case ToValidate = 'to_validate';
    case Validated = 'validated';
    case Sent = 'sent';
    case FollowedUp = 'followed_up';
    case Interview = 'interview';
    case Rejected = 'rejected';
    case Abandoned = 'abandoned';

    public function getLabel(): string
    {
        return match ($this) {
            self::ToValidate => 'À valider',
            self::Validated => 'Validée',
            self::Sent => 'Envoyée',
            self::FollowedUp => 'Relancée',
            self::Interview => 'Entretien',
            self::Rejected => 'Refus',
            self::Abandoned => 'Abandonnée',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::ToValidate => 'gray',
            self::Validated => 'info',
            self::Sent => 'primary',
            self::FollowedUp => 'warning',
            self::Interview => 'success',
            self::Rejected => 'danger',
            self::Abandoned => 'gray',
        };
    }
}
