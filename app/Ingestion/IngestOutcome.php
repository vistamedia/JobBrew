<?php

namespace App\Ingestion;

/**
 * What the ingestion did with an incoming offer.
 */
enum IngestOutcome: string
{
    /** Unknown offer: created. */
    case Created = 'created';

    /** Known offer seen at another source: new sighting, no new analysis. */
    case Duplicate = 'duplicate';

    /** Known offer back at the same source with a new identifier, a new date or a near-identical text. */
    case Repost = 'repost';

    /** Same offer, same identifier, same date: only its last sighting date changes. */
    case SeenAgain = 'seen_again';
}
