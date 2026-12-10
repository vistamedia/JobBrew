<?php

namespace App\Ingestion\Filters;

/**
 * Framework the profile does not master, required at a confirmed level: Symfony, React, Vue, Angular.
 */
final class UnmasteredFrameworkFilter extends TitleKeywordFilter
{
    public function key(): string
    {
        return 'unmastered_framework';
    }
}
