<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Geo\Communes;
use App\Models\ProfileSetting;

/**
 * Parameters of the exclusion filters, read from the master profile, never
 * written in the code (decision 0038):
 *
 * - "exclusion_filters": one item per filter, with its rule text, its keywords
 *   and its exceptions; a filter missing from the profile is not applied;
 * - "locations": the accepted places (city and radius, department, full remote);
 * - "salary.floor": the minimum yearly gross salary.
 */
final readonly class FilterParameters
{
    /**
     * @param  array<string, array{rule: string, keywords: list<string>, exceptions: list<string>}>  $filters
     * @param  list<LocationZone>  $zones
     */
    public function __construct(
        public array $filters,
        public array $zones = [],
        public bool $remoteAccepted = false,
        public ?int $salaryFloor = null,
    ) {}

    public static function fromProfile(Communes $communes): self
    {
        $filters = [];

        foreach ((array) ProfileSetting::valueOf('exclusion_filters', []) as $item) {
            if (! is_array($item) || blank($item['key'] ?? null)) {
                continue;
            }

            $filters[(string) $item['key']] = [
                'rule' => (string) ($item['rule'] ?? $item['key']),
                'keywords' => self::strings($item['keywords'] ?? []),
                'exceptions' => self::strings($item['exceptions'] ?? []),
            ];
        }

        $zones = [];
        $remoteAccepted = false;

        foreach ((array) ProfileSetting::valueOf('locations', []) as $location) {
            if (! is_array($location)) {
                continue;
            }

            $label = (string) ($location['label'] ?? $location['city'] ?? $location['department'] ?? '');

            if (filled($location['remote'] ?? null) && ! in_array($location['remote'], ['none', 'partial', false], true)) {
                $remoteAccepted = true;
            }

            if (filled($location['department'] ?? null)) {
                $zones[] = new LocationZone($label, department: strtoupper((string) $location['department']));
            }

            if (filled($location['city'] ?? null)) {
                $postcode = filled($location['postcode'] ?? null) ? (string) $location['postcode'] : null;
                $centre = $communes->centre((string) $location['city'], $postcode);

                if ($centre !== null) {
                    $radius = $location['radius_km'] ?? null;
                    $zones[] = new LocationZone($label, centre: $centre, radiusKm: is_numeric($radius) ? (float) $radius : null);
                }
            }
        }

        $floor = ProfileSetting::valueOf('salary', [])['floor'] ?? null;

        return new self($filters, $zones, $remoteAccepted, is_numeric($floor) ? (int) $floor : null);
    }

    public function has(string $key): bool
    {
        return isset($this->filters[$key]);
    }

    public function rule(string $key): string
    {
        return $this->filters[$key]['rule'] ?? $key;
    }

    /**
     * @return list<string>
     */
    public function keywords(string $key): array
    {
        return $this->filters[$key]['keywords'] ?? [];
    }

    /**
     * @return list<string>
     */
    public function exceptions(string $key): array
    {
        return $this->filters[$key]['exceptions'] ?? [];
    }

    /**
     * @return list<string>
     */
    private static function strings(mixed $values): array
    {
        return array_values(array_filter(
            array_map(fn (mixed $value): string => trim((string) $value), is_array($values) ? $values : []),
            fn (string $value): bool => $value !== '',
        ));
    }
}
