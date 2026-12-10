<?php

namespace App\Ingestion\Alerts;

use App\Ingestion\IncomingOffer;

/**
 * Extracts the offers of the alert e-mails of one platform.
 * The system never opens the links of an alert: they are kept as written.
 */
interface AlertParser
{
    /**
     * Short name stored in alert_emails.parser.
     */
    public function name(): string;

    /**
     * Whether the parser reads the e-mails of this sender domain.
     */
    public function supports(string $domain): bool;

    /**
     * Offers of the e-mail; none for an e-mail without offers (newsletter).
     *
     * @return list<IncomingOffer>
     */
    public function parse(?string $text, ?string $html, ?int $alertEmailId = null): array;
}
