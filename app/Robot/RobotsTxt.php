<?php

namespace App\Robot;

/**
 * Rules of https://candidat.francetravail.fr/robots.txt (group "User-agent: *"),
 * as read on 2026-12-10 (decision 0045). Every address the robot produces is
 * checked against them; a test keeps the robot within them.
 */
final class RobotsTxt
{
    /** "Disallow" lines; "*" matches any sequence, a rule matches the start of the path and query. */
    public const array DISALLOW = [
        '/mobiville/ville/*',
        '/mobiville/villes?*',
        '/allocations-et-aides/',
        '*allocations-et-aides',
        '/espacepersonnel/',
        '/compte/',
        '*JSESSIONID*',
        '*jsessionid*',
        '/offres/emploi:landingbuttongooglestore*',
        '/offres/emploi:landingbuttonapplestore*',
        '/offres/recherchesenregistrees',
        '/offres/selection',
        '/offres/emploi:redirection*',
        '*motsCles=*',
        '*t:ac=*',
        '/candidat/situationadministrative/',
        '/formations/comparateur',
        '/formations/suivi',
        '/formations/devis',
        '/formations/recherchesenregistrees',
        '/formations/recherche:clickconnectioncandidatboutonrechercheenreg*',
        '/formations/recherche.voletdetail*',
        '/formations/recherche.blocresultatrecherche*',
        '/formations/detail.blocprendrerendezvous*',
        '/formations/detail.blocdetails*',
    ];

    public static function allows(string $url): bool
    {
        $parts = parse_url($url);
        $target = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        foreach (self::DISALLOW as $rule) {
            $pattern = '#^'.str_replace('\*', '.*', preg_quote($rule, '#')).'#';

            if (preg_match($pattern, $target) === 1) {
                return false;
            }
        }

        return true;
    }
}
