<?php

namespace App\Ingestion\Alerts;

/**
 * Chooses the parser of an alert e-mail from the domain of its sender, never
 * from the exact address (specification). An unknown platform has no parser:
 * its e-mails wait for the AI fallback (step 5).
 */
final class AlertParsers
{
    /** @var list<AlertParser> */
    private readonly array $parsers;

    public function __construct()
    {
        $this->parsers = [new LinkedinAlertParser, new FreeworkAlertParser];
    }

    public function forSender(?string $sender): ?AlertParser
    {
        $domain = self::domain($sender);

        if ($domain === null) {
            return null;
        }

        foreach ($this->parsers as $parser) {
            if ($parser->supports($domain)) {
                return $parser;
            }
        }

        return null;
    }

    /**
     * Domain of a From header: "linkedin.com" for "LinkedIn <jobalerts-noreply@linkedin.com>".
     */
    public static function domain(?string $sender): ?string
    {
        if (preg_match('/@([A-Za-z0-9.-]+)>?\s*$/', trim((string) $sender), $match) !== 1) {
            return null;
        }

        return strtolower($match[1]);
    }

    /**
     * Whether the domain is $domain itself or one of its subdomains.
     */
    public static function belongsTo(string $domain, string $registered): bool
    {
        return $domain === $registered || str_ends_with($domain, '.'.$registered);
    }
}
