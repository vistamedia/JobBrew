<?php

namespace App\Models;

use App\Models\Concerns\RecordsRevisions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A professional experience of the master profile, with its achievements (proofs).
 */
#[Fillable(['period', 'role', 'organisation', 'achievements', 'position'])]
class Experience extends Model
{
    use HasFactory, RecordsRevisions;

    public function revisionLabel(): string
    {
        return "{$this->role} — {$this->organisation}";
    }

    protected function casts(): array
    {
        return [
            'achievements' => 'array',
            'position' => 'integer',
        ];
    }
}
