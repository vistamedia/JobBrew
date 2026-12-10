<?php

namespace App\Models;

use App\Models\Concerns\RecordsRevisions;
use App\Profile\ProfileSettingKey;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A criterion or text of the master profile, stored as JSON under a key
 * (places, contracts, salary, filters, pitch, writing rules, forbidden terms...).
 */
#[Fillable(['key', 'value'])]
class ProfileSetting extends Model
{
    use HasFactory, RecordsRevisions;

    /**
     * Value of a setting, or the default when it does not exist.
     */
    public static function valueOf(string $key, mixed $default = null): mixed
    {
        return static::query()->firstWhere('key', $key)?->value ?? $default;
    }

    public function revisionLabel(): string
    {
        return ProfileSettingKey::label($this->key);
    }

    protected function casts(): array
    {
        return [
            'value' => 'json',
        ];
    }
}
