<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * AI driver behind the AiClient interface (ai_calls.driver).
 *
 * Values are stored in English; labels are shown in French in Filament (decision 0031).
 */
enum AiDriver: string implements HasLabel
{
    case ClaudeCode = 'claude_code';
    case AnthropicApi = 'anthropic_api';

    public function getLabel(): string
    {
        return match ($this) {
            self::ClaudeCode => 'Claude Code (abonnement)',
            self::AnthropicApi => 'API Anthropic',
        };
    }
}
