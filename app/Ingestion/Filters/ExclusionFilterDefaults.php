<?php

namespace App\Ingestion\Filters;

use Illuminate\Support\Facades\File;

/**
 * Default keywords and exceptions of the exclusion filters
 * (database/data/exclusion-filter-defaults.json, decision 0038).
 *
 * They are copied into the master profile once, next to each filter rule,
 * for the filters that have none yet; afterwards they change in Filament.
 */
final class ExclusionFilterDefaults
{
    /**
     * Adds the default keywords and exceptions to the filters that lack them.
     *
     * @param  array<int, mixed>  $filters  Items of the profile setting "exclusion_filters".
     * @return array<int, mixed>
     */
    public static function complete(array $filters): array
    {
        $defaults = self::defaults();

        return array_map(function (mixed $item) use ($defaults): mixed {
            if (! is_array($item) || ! isset($defaults[$item['key'] ?? null])) {
                return $item;
            }

            foreach (['keywords', 'exceptions'] as $field) {
                if (! array_key_exists($field, $item)) {
                    $item[$field] = $defaults[$item['key']][$field] ?? [];
                }
            }

            return $item;
        }, $filters);
    }

    /**
     * @return array<string, array{keywords: list<string>, exceptions: list<string>}>
     */
    public static function defaults(): array
    {
        $data = json_decode(File::get(database_path('data/exclusion-filter-defaults.json')), true, flags: JSON_THROW_ON_ERROR);

        return $data['filters'];
    }
}
