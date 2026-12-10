<?php

namespace App\Ingestion\Geo;

use App\Ingestion\Normalization\Text;
use RuntimeException;

/**
 * French communes, read from a versioned public dataset (database/data/geo),
 * so the location filter needs no network call (decision 0039).
 *
 * Understands the place texts of the sources: "69 - Lyon 3e" (France Travail),
 * "Paris, Île-de-France, France" (LinkedIn), "38100, Grenoble, Auvergne-Rhône-Alpes"
 * (Free-Work), or a plain city name.
 */
final class Communes
{
    /** Folded names that are not a commune. */
    private const array COUNTRY_WORDS = ['france', 'france metropolitaine', 'europe', 'monde', 'worldwide'];

    /** Words dropped from a place before the lookup. */
    private const array NOISE_WORDS = ['remote', 'hybrid', 'hybride', 'on site', 'onsite', 'dept', 'departement', 'metropole', 'area'];

    /** Region aliases met in alerts, in addition to the official names. */
    private const array REGION_ALIASES = ['paca' => '93', 'idf' => '11', 'region parisienne' => '11'];

    /** @var list<array{0: string, 1: string, 2: list<string>, 3: string, 4: string, 5: float, 6: float, 7: int}> */
    private array $rows = [];

    /** @var array<string, list<int>> */
    private array $byName = [];

    /** @var array<string, list<int>> */
    private array $byPostcode = [];

    /** @var array<string, string> Folded region name => region code. */
    private array $regions = [];

    private bool $loaded = false;

    /** @var array<string, array{rows: array, byName: array, byPostcode: array, regions: array}> Index per file, shared by the whole process. */
    private static array $cache = [];

    /** @var array<string, list<Commune>> Arrondissements of Paris, Lyon and Marseille, per file. */
    private static array $arrondissements = [];

    public function __construct(
        private readonly string $communesPath,
        private readonly string $regionsPath,
        private readonly ?string $arrondissementsPath = null,
    ) {}

    /**
     * Centre of a place of the profile: the arrondissement when the postcode
     * designates one of Paris, Lyon or Marseille ("Paris", "75016"), else the commune.
     */
    public function centre(string $city, ?string $postcode = null): ?Commune
    {
        if ($postcode !== null) {
            foreach ($this->arrondissements() as $arrondissement) {
                if (in_array($postcode, $arrondissement->postcodes, true) && self::foldName($arrondissement->name) === self::foldName($city)) {
                    return $arrondissement;
                }
            }
        }

        return $this->find($city, $postcode) ?? $this->locate($city);
    }

    /**
     * Commune designated by a place text, or null for a region, a country or an unknown place.
     */
    public function locate(?string $place): ?Commune
    {
        $parsed = $this->parse($place);

        if ($parsed === null) {
            return null;
        }

        foreach ($parsed['names'] as $name) {
            $commune = $this->find($name, $parsed['postcode'], $parsed['department'], $parsed['region']);

            if ($commune !== null) {
                return $commune;
            }
        }

        if ($parsed['postcode'] !== null) {
            return $this->best($this->byPostcode[$parsed['postcode']] ?? [], null, $parsed['department'], null);
        }

        return null;
    }

    /**
     * Department code of a place: the France Travail prefix, or the commune's department.
     */
    public function department(?string $place): ?string
    {
        $parsed = $this->parse($place);

        return $parsed['department'] ?? $this->locate($place)?->department;
    }

    /**
     * The most populated commune of that name, narrowed by postcode, department and region when given.
     */
    public function find(string $name, ?string $postcode = null, ?string $department = null, ?string $region = null): ?Commune
    {
        $this->load();

        return $this->best($this->byName[self::foldName($name)] ?? [], $postcode, $department, $region);
    }

    public function isRegion(string $text): bool
    {
        $this->load();

        return isset($this->regions[Text::fold($text)]);
    }

    /**
     * @return list<Commune>
     */
    private function arrondissements(): array
    {
        if ($this->arrondissementsPath === null) {
            return [];
        }

        return self::$arrondissements[$this->arrondissementsPath] ??= array_map(function (string $line): Commune {
            [$insee, $name, $postcodes, $department, $region, $latitude, $longitude, $population] = explode(';', $line);

            return new Commune($insee, $name, explode(' ', $postcodes), $department, $region, (float) $latitude, (float) $longitude, (int) $population);
        }, array_slice(file($this->arrondissementsPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], 1));
    }

    /**
     * @return array{names: list<string>, postcode: ?string, department: ?string, region: ?string}|null
     */
    private function parse(?string $place): ?array
    {
        $place = trim((string) $place);

        if ($place === '') {
            return null;
        }

        $this->load();
        $department = null;
        $postcode = null;
        $region = null;
        $names = [];

        if (preg_match('/^\s*(\d{2,3}|2A|2B)\s+-\s+(.+)$/iu', $place, $match) === 1) {
            $department = strtoupper($match[1]);
            $place = $match[2];
        }

        foreach (preg_split('/\s*[,(\/]\s*|\)/u', $place) ?: [] as $part) {
            if (preg_match('/\b(\d{5})\b/', $part, $match) === 1) {
                $postcode = $match[1];
                $part = str_replace($match[1], '', $part);
            }

            $folded = Text::fold($part);

            if (isset($this->regions[$folded])) {
                $region = $this->regions[$folded];

                continue;
            }

            if ($folded === '' || in_array($folded, self::COUNTRY_WORDS, true)) {
                continue;
            }

            $name = self::foldName($part);

            if ($name !== '') {
                $names[] = $name;
            }
        }

        return ['names' => $names, 'postcode' => $postcode, 'department' => $department, 'region' => $region];
    }

    /**
     * Folded commune name: no arrondissement, no "Cedex", "St" written "saint".
     */
    private static function foldName(string $name): string
    {
        $folded = Text::fold($name);
        $folded = preg_replace('/\bcedex(\s+\d+)?\b/', '', $folded) ?? $folded;
        $folded = preg_replace('/\s+\d{1,2}\s*(e|er|eme)?(\s+arrondissement)?$/', '', $folded) ?? $folded;
        $folded = preg_replace(['/^st\s/', '/\sst\s/', '/^ste\s/', '/\sste\s/'], ['saint ', ' saint ', 'sainte ', ' sainte '], $folded) ?? $folded;

        foreach (self::NOISE_WORDS as $word) {
            $folded = str_replace(" {$word} ", ' ', " {$folded} ");
        }

        return trim(preg_replace('/\s+/', ' ', $folded) ?? $folded);
    }

    /**
     * @param  list<int>  $indexes
     */
    private function best(array $indexes, ?string $postcode, ?string $department, ?string $region): ?Commune
    {
        $candidates = array_map(fn (int $index): array => $this->rows[$index], $indexes);

        if ($department !== null) {
            $candidates = array_values(array_filter($candidates, fn (array $row): bool => $row[3] === $department));
        }

        foreach ([[2, $postcode], [4, $region]] as [$column, $value]) {
            if ($value === null) {
                continue;
            }

            $narrowed = array_values(array_filter(
                $candidates,
                fn (array $row): bool => $column === 2 ? in_array($value, $row[2], true) : $row[4] === $value,
            ));

            if ($narrowed !== []) {
                $candidates = $narrowed;
            }
        }

        if ($candidates === []) {
            return null;
        }

        usort($candidates, fn (array $a, array $b): int => $b[7] <=> $a[7]);
        [$insee, $name, $postcodes, $departmentCode, $regionCode, $latitude, $longitude, $population] = $candidates[0];

        return new Commune($insee, $name, $postcodes, $departmentCode, $regionCode, $latitude, $longitude, $population);
    }

    private function load(): void
    {
        if ($this->loaded) {
            return;
        }

        if (isset(self::$cache[$this->communesPath])) {
            ['rows' => $this->rows, 'byName' => $this->byName, 'byPostcode' => $this->byPostcode, 'regions' => $this->regions] = self::$cache[$this->communesPath];
            $this->loaded = true;

            return;
        }

        $handle = @gzopen($this->communesPath, 'rb');

        if ($handle === false) {
            throw new RuntimeException("Fichier des communes introuvable : {$this->communesPath}");
        }

        gzgets($handle);

        while (($line = gzgets($handle)) !== false) {
            [$insee, $name, $postcodes, $department, $region, $latitude, $longitude, $population] = explode(';', rtrim($line, "\r\n"));
            $index = count($this->rows);
            $postcodeList = $postcodes === '' ? [] : explode(' ', $postcodes);
            $this->rows[] = [$insee, $name, $postcodeList, $department, $region, (float) $latitude, (float) $longitude, (int) $population];
            $this->byName[self::foldName($name)][] = $index;

            foreach ($postcodeList as $postcode) {
                $this->byPostcode[$postcode][] = $index;
            }
        }

        gzclose($handle);

        foreach (array_slice(file($this->regionsPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [], 1) as $line) {
            [$code, $name] = explode(';', $line, 2);
            $this->regions[Text::fold($name)] = $code;
        }

        $this->regions += self::REGION_ALIASES;
        $this->loaded = true;

        self::$cache[$this->communesPath] = [
            'rows' => $this->rows, 'byName' => $this->byName, 'byPostcode' => $this->byPostcode, 'regions' => $this->regions,
        ];
    }
}
