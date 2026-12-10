<?php

namespace App\Ingestion\Geo;

/**
 * A French commune, with the centre used to measure distances.
 */
final readonly class Commune
{
    /**
     * @param  list<string>  $postcodes
     */
    public function __construct(
        public string $insee,
        public string $name,
        public array $postcodes,
        public string $department,
        public string $region,
        public float $latitude,
        public float $longitude,
        public int $population,
    ) {}

    /**
     * Great-circle distance to a point, in kilometres.
     */
    public function distanceTo(float $latitude, float $longitude): float
    {
        return self::distance($this->latitude, $this->longitude, $latitude, $longitude);
    }

    public static function distance(float $latitudeA, float $longitudeA, float $latitudeB, float $longitudeB): float
    {
        $earthRadius = 6371.0;
        $dLat = deg2rad($latitudeB - $latitudeA);
        $dLon = deg2rad($longitudeB - $longitudeA);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($latitudeA)) * cos(deg2rad($latitudeB)) * sin($dLon / 2) ** 2;

        return 2 * $earthRadius * asin(min(1.0, sqrt($a)));
    }
}
