<?php

namespace App\Ingestion\Filters;

/**
 * Main stack other than PHP: Java, .NET, Python, Go...
 */
final class NonPhpStackFilter extends TitleKeywordFilter
{
    public function key(): string
    {
        return 'non_php_stack';
    }
}
