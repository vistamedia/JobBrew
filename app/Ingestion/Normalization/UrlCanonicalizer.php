<?php

namespace App\Ingestion\Normalization;

/**
 * Canonical link of an offer: the original link without tracking parameters,
 * used for deduplication. The original link is always kept as received.
 */
final class UrlCanonicalizer
{
    /** Query parameters that only track the click. */
    private const array TRACKING_PARAMETERS = [
        'trk', 'trkemail', 'trackingid', 'refid', 'lipi', 'midtoken', 'midsig', 'eid', 'otptoken',
        'alertaction', 'savedsearchid', 'savedsearchauthtoken', 'fbclid', 'gclid', 'msclkid', 'mc_cid', 'mc_eid',
        'xtor', 'at_medium', 'at_campaign', 'ref', 'referer', 'from', 'origin',
    ];

    /** Prefixes of tracking parameters (utm_source, mtm_campaign, pk_kwd...). */
    private const array TRACKING_PREFIXES = ['utm_', 'mtm_', 'pk_', 'at_'];

    public static function canonical(?string $url): ?string
    {
        $url = trim((string) $url);

        if ($url === '') {
            return null;
        }

        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host']) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return null;
        }

        $host = strtolower($parts['host']);
        $path = $parts['path'] ?? '/';

        if ($linkedin = self::linkedin($host, $path, $parts['query'] ?? '')) {
            return $linkedin;
        }

        $query = self::cleanQuery($parts['query'] ?? '');
        $path = $path === '/' ? '/' : rtrim($path, '/');

        return 'https://'.$host.$path.($query === '' ? '' : '?'.$query);
    }

    /**
     * LinkedIn job links: /comm/jobs/view/123, /jobs/view/title-at-company-123, ?currentJobId=123.
     */
    private static function linkedin(string $host, string $path, string $query): ?string
    {
        if ($host !== 'linkedin.com' && ! str_ends_with($host, '.linkedin.com')) {
            return null;
        }

        if (preg_match('#/jobs/view/(?:[^/]*-)?(\d+)/?$#', $path, $match) === 1) {
            return "https://www.linkedin.com/jobs/view/{$match[1]}/";
        }

        parse_str($query, $parameters);

        if (isset($parameters['currentJobId']) && ctype_digit((string) $parameters['currentJobId'])) {
            return "https://www.linkedin.com/jobs/view/{$parameters['currentJobId']}/";
        }

        return null;
    }

    private static function cleanQuery(string $query): string
    {
        if ($query === '') {
            return '';
        }

        $kept = [];

        foreach (explode('&', $query) as $pair) {
            if ($pair === '') {
                continue;
            }

            $name = strtolower(urldecode(explode('=', $pair, 2)[0]));

            if (in_array($name, self::TRACKING_PARAMETERS, true) || self::hasTrackingPrefix($name)) {
                continue;
            }

            $kept[] = $pair;
        }

        sort($kept);

        return implode('&', $kept);
    }

    private static function hasTrackingPrefix(string $name): bool
    {
        foreach (self::TRACKING_PREFIXES as $prefix) {
            if (str_starts_with($name, $prefix)) {
                return true;
            }
        }

        return false;
    }
}
