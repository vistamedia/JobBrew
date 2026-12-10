<?php

use App\Ingestion\Filters\ExclusionFilterDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Gives each exclusion filter of an already imported master profile its default
 * keywords and exceptions (decision 0038). A filter that has some keeps them;
 * a database without a profile is left untouched (the import adds them).
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->rewrite(fn (array $filters): array => ExclusionFilterDefaults::complete($filters));
    }

    public function down(): void
    {
        $this->rewrite(fn (array $filters): array => array_map(
            fn (mixed $item): mixed => is_array($item) ? array_diff_key($item, ['keywords' => true, 'exceptions' => true]) : $item,
            $filters,
        ));
    }

    /**
     * @param  callable(array<int, mixed>): array<int, mixed>  $change
     */
    private function rewrite(callable $change): void
    {
        $row = DB::table('profile_settings')->where('key', 'exclusion_filters')->first();

        if ($row === null) {
            return;
        }

        $filters = json_decode($row->value, true);

        if (! is_array($filters)) {
            return;
        }

        $changed = $change($filters);

        if ($changed !== $filters) {
            DB::table('profile_settings')->where('id', $row->id)->update([
                'value' => json_encode($changed, JSON_UNESCAPED_UNICODE),
                'updated_at' => now(),
            ]);
        }
    }
};
