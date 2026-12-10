<?php

namespace App\Ingestion\Filters;

use App\Ingestion\Geo\Commune;

/**
 * A place accepted by the master profile: a city and a radius, or a department.
 */
final readonly class LocationZone
{
    /** Margin added to the radius, for coordinates given at the commune centre. */
    private const float TOLERANCE_KM = 1.0;

    public function __construct(
        public string $label,
        public ?Commune $centre = null,
        public ?float $radiusKm = null,
        public ?string $department = null,
    ) {}

    public function contains(?float $latitude, ?float $longitude, ?string $department): bool
    {
        if ($this->department !== null) {
            return $department !== null && strtoupper($department) === $this->department;
        }

        if ($this->centre === null || $latitude === null || $longitude === null) {
            return false;
        }

        return $this->centre->distanceTo($latitude, $longitude) <= ($this->radiusKm ?? 0.0) + self::TOLERANCE_KM;
    }
}
