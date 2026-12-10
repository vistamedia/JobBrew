<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A France Travail search, run by the robot at each run (decision 0045): a
 * professional domain, a place and contracts, never keywords, which robots.txt
 * closes. Keywords and broad title words sort the listed offers in Laravel.
 */
#[Fillable(['keywords', 'title_words', 'location', 'location_code', 'radius_km', 'contracts', 'domain', 'resume_since', 'active'])]
class SearchQuery extends Model
{
    /**
     * Short name shown in the run log and in the errors.
     */
    public function label(): string
    {
        $place = $this->location.($this->radius_km !== null && $this->isCommune() ? " et {$this->radius_km} km" : '');

        return "{$place}, ".implode(' et ', $this->contracts ?? []);
    }

    /**
     * Whether the place is a commune (INSEE code), around which a radius applies, rather than a department.
     */
    public function isCommune(): bool
    {
        return preg_match('/^\d[\dAB]\d{3}$/', (string) $this->location_code) === 1;
    }

    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'title_words' => 'array',
            'contracts' => 'array',
            'radius_km' => 'integer',
            'resume_since' => 'datetime',
            'active' => 'boolean',
        ];
    }
}
