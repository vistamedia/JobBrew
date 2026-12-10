<?php

namespace App\Models;

use App\Models\Concerns\RecordsRevisions;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

/**
 * A version of the CV (developer, SME, ATS). The PDF lives in storage/app/private, never in Git.
 */
#[Fillable(['key', 'name', 'title', 'audience', 'file_path', 'target_roles'])]
class CvVersion extends Model
{
    use HasFactory, RecordsRevisions;

    public function revisionLabel(): string
    {
        return $this->name;
    }

    public function fileExists(): bool
    {
        return $this->file_path !== null && Storage::disk('local')->exists($this->file_path);
    }

    protected function casts(): array
    {
        return [
            'target_roles' => 'array',
        ];
    }
}
