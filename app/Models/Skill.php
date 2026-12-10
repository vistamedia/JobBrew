<?php

namespace App\Models;

use App\Enums\SkillLevel;
use App\Models\Concerns\RecordsRevisions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A skill of the master profile. The analysis never rates a skill above this level.
 */
#[Fillable(['name', 'level', 'proof', 'position'])]
class Skill extends Model
{
    use HasFactory, RecordsRevisions;

    public function revisionLabel(): string
    {
        return $this->name;
    }

    protected function casts(): array
    {
        return [
            'level' => SkillLevel::class,
            'position' => 'integer',
        ];
    }
}
