<?php

namespace App\Ingestion\Alerts;

use App\Enums\SourceType;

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
     * Source of the offers of an e-mail, from the domain of its sender: Welcome
     * to the Jungle has its own source before having a parser; any other
     * platform without parser is "Autres alertes e-mail" (decision 0059).
     */
    public static function sourceTypeFor(?string $sender): SourceType
    {
        $domain = self::domain($sender) ?? '';

        return match (true) {
            self::belongsTo($domain, 'linkedin.com') => SourceType::GmailLinkedin,
            self::belongsTo($domain, 'free-work.com') => SourceType::GmailFreework,
            self::belongsTo($domain, 'welcometothejungle.com'), self::belongsTo($domain, 'wttj.co') => SourceType::GmailWttj,
            default => SourceType::GmailOther,
        };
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
