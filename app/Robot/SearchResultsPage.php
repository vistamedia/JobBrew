<?php

namespace App\Robot;

use App\Ingestion\Normalization\Text;
use Carbon\CarbonImmutable;
use Dom\Element;
use Dom\HTMLDocument;
use InvalidArgumentException;

/**
 * A result page of https://candidat.francetravail.fr/offres/recherche, read by
 * the robot (decision 0045): the number of offers found, and for each listed
 * offer its number, title, company, place, contract, excerpt and publication date.
 */
final readonly class SearchResultsPage
{
    /**
     * @param  list<ListedOffer>  $offers
     */
    public function __construct(
        public int $total,
        public array $offers,
        public bool $hasMore,
    ) {}

    /**
     * @throws InvalidArgumentException when the page is not a result page (the site changed).
     */
    public static function parse(string $html, ?CarbonImmutable $today = null): self
    {
        $today ??= CarbonImmutable::today();
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR | LIBXML_COMPACT);
        $heading = self::resultHeading($document);
        $offers = [];

        foreach ($document->querySelectorAll('li.result[data-id-offre]') as $item) {
            $offer = self::offer($item, $today);

            if ($offer !== null) {
                $offers[$offer->externalId] ??= $offer;
            }
        }

        $total = self::total($heading?->textContent);

        if ($total === null) {
            if ($offers === [] && str_contains(Text::fold($document->body?->textContent), 'aucune offre')) {
                return new self(0, [], false);
            }

            throw new InvalidArgumentException('Page de résultats de France Travail illisible : nombre d\'offres introuvable (le site a peut-être changé).');
        }

        if ($total > 0 && $offers === []) {
            throw new InvalidArgumentException("Page de résultats de France Travail illisible : {$total} offres annoncées, aucune trouvée (le site a peut-être changé).");
        }

        $hasMore = $document->querySelector('a[href*="afficherplusderesultats"]') !== null;

        return new self($total, array_values($offers), $hasMore);
    }

    /**
     * Publication day from the label of the list: "Publié aujourd'hui", "Publié hier", "Publié il y a 3 jours".
     */
    public static function publishedOn(?string $label, CarbonImmutable $today): ?CarbonImmutable
    {
        $folded = Text::fold($label);

        return match (true) {
            str_contains($folded, 'aujourd hui') => $today,
            str_contains($folded, 'hier') => $today->subDay(),
            preg_match('/il y a plus de (\d+) jours?/', $folded, $match) === 1 => $today->subDays((int) $match[1] + 1),
            preg_match('/il y a (\d+) jours?/', $folded, $match) === 1 => $today->subDays((int) $match[1]),
            default => null,
        };
    }

    private static function resultHeading(HTMLDocument $document): ?Element
    {
        foreach ($document->querySelectorAll('h1') as $heading) {
            if (preg_match('/\d[\d\s\x{00A0}\x{202F}]*\s*offres?\b/u', $heading->textContent) === 1) {
                return $heading;
            }
        }

        return null;
    }

    private static function total(?string $heading): ?int
    {
        if ($heading === null || preg_match('/(\d[\d\s\x{00A0}\x{202F}]*)\s*offres?\b/u', $heading, $match) !== 1) {
            return null;
        }

        return (int) preg_replace('/\D/', '', $match[1]);
    }

    private static function offer(Element $item, CarbonImmutable $today): ?ListedOffer
    {
        $id = trim((string) $item->getAttribute('data-id-offre'));
        $title = self::text($item->querySelector('.media-heading-title') ?? $item->querySelector('h2'));

        if ($id === '' || $title === null) {
            return null;
        }

        $subtext = $item->querySelector('p.subtext');
        $location = self::text($subtext?->querySelector('span'));
        $company = null;

        if ($subtext !== null) {
            $before = '';

            foreach ($subtext->childNodes as $node) {
                if ($node instanceof Element) {
                    break;
                }

                $before .= $node->textContent;
            }

            // "Taranis Data - " before the place: the dash may be followed by a non-breaking space.
            $company = self::clean(preg_replace('/[\s\x{00A0}]*-[\s\x{00A0}]*$/u', '', $before));
        }

        $contract = self::text($item->querySelector('p.contrat.visible-xs, p.contrat.visible-xs-inline-block, p.contrat'));
        $contract = $contract === null ? null : self::clean(explode(' - ', $contract)[0]);

        $date = $item->querySelector('p.date');
        $label = null;

        if ($date !== null) {
            $label = '';

            foreach ($date->childNodes as $node) {
                if ($node instanceof Element) {
                    break;
                }

                $label .= $node->textContent;
            }

            $label = self::clean($label);
        }

        return new ListedOffer(
            externalId: $id,
            title: $title,
            company: $company,
            location: $location,
            contract: $contract,
            excerpt: self::text($item->querySelector('p.description'), keepLines: true),
            publishedLabel: $label,
            publishedOn: self::publishedOn($label, $today),
        );
    }

    private static function text(?Element $element, bool $keepLines = false): ?string
    {
        if ($element === null) {
            return null;
        }

        if ($keepLines) {
            $text = trim(preg_replace('/[ \t]+/', ' ', $element->textContent) ?? '');

            return $text === '' ? null : $text;
        }

        return self::clean($element->textContent);
    }

    private static function clean(?string $text): ?string
    {
        $text = trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', (string) $text) ?? '');

        return $text === '' ? null : $text;
    }
}
