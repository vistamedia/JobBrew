<?php

namespace App\Models;

use App\Enums\SourceType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Origin of the offers; the five rows are inserted by the migration (decision 0032).
 */
#[Fillable(['name', 'type', 'active'])]
class Source extends Model
{
    public static function ofType(SourceType $type): self
    {
        return static::query()->where('type', $type)->firstOrFail();
    }

    /** @return HasMany<Offer, $this> */
    public function offers(): HasMany
    {
        return $this->hasMany(Offer::class);
    }

    protected function casts(): array
    {
        return [
            'type' => SourceType::class,
            'active' => 'boolean',
        ];
    }
}
