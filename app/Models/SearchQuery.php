<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A France Travail search, read by n8n at each run (step 4).
 */
#[Fillable(['keywords', 'location', 'location_code', 'radius_km', 'contracts', 'active'])]
class SearchQuery extends Model
{
    protected function casts(): array
    {
        return [
            'keywords' => 'array',
            'contracts' => 'array',
            'radius_km' => 'integer',
            'active' => 'boolean',
        ];
    }
}
