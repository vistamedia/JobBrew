<?php

namespace App\Models;

use App\Robot\ListingDecision;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An offer seen in a France Travail result page by the robot (decision 0045),
 * with why its full page was read or not.
 */
#[Fillable([
    'source_id', 'search_query_id', 'external_id', 'title', 'company', 'location', 'contract', 'excerpt',
    'published_label', 'published_on', 'decision', 'reason', 'first_run_id', 'first_seen_at', 'last_seen_at',
    'fetched_at', 'error',
])]
class SearchResult extends Model
{
    /** @return BelongsTo<SearchQuery, $this> */
    public function searchQuery(): BelongsTo
    {
        return $this->belongsTo(SearchQuery::class);
    }

    /** @return BelongsTo<Run, $this> */
    public function firstRun(): BelongsTo
    {
        return $this->belongsTo(Run::class, 'first_run_id');
    }

    protected function casts(): array
    {
        return [
            'decision' => ListingDecision::class,
            'published_on' => 'date',
            'first_seen_at' => 'datetime',
            'last_seen_at' => 'datetime',
            'fetched_at' => 'datetime',
        ];
    }
}
