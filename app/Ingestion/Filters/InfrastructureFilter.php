<?php

namespace App\Ingestion\Filters;

/**
 * Job centred on infrastructure, networks, systems or DevOps.
 */
final class InfrastructureFilter extends TitleKeywordFilter
{
    public function key(): string
    {
        return 'infrastructure';
    }
}
