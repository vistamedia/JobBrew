<?php

namespace App\Ai;

use App\Enums\AiDriver;
use App\Models\Setting;

/**
 * AI settings chosen in "Paramètres": driver, model, effort, monthly budget of
 * the API driver, daily cap of the subscription driver (decisions 0053 and 0057).
 */
final readonly class AiSettings
{
    public const string DEFAULT_MODEL = 'claude-opus-5-5';

    public const string DEFAULT_EFFORT = 'medium';

    public function __construct(
        public AiDriver $driver,
        public string $model,
        public string $effort,
        public float $monthlyBudgetEur,
        public int $dailyCallCap,
    ) {}

    public static function current(): self
    {
        $model = (string) Setting::valueOf(Setting::AI_MODEL, self::DEFAULT_MODEL);
        $effort = (string) Setting::valueOf(Setting::AI_EFFORT, self::DEFAULT_EFFORT);
        $budget = Setting::valueOf(Setting::AI_MONTHLY_BUDGET, 20);

        return new self(
            driver: AiDriver::tryFrom((string) Setting::valueOf(Setting::AI_DRIVER, AiDriver::ClaudeCode->value)) ?? AiDriver::ClaudeCode,
            model: array_key_exists($model, self::models()) ? $model : self::DEFAULT_MODEL,
            effort: array_key_exists($effort, self::efforts()) ? $effort : self::DEFAULT_EFFORT,
            monthlyBudgetEur: is_numeric($budget) ? max(0.0, (float) $budget) : 20.0,
            dailyCallCap: max(0, Setting::integer(Setting::AI_DAILY_CAP, 40)),
        );
    }

    /**
     * Models offered, with their label and price in US dollars per million tokens.
     *
     * @return array<string, array{label: string, input: float, output: float, cache_write: float, cache_read: float}>
     */
    public static function models(): array
    {
        return config('jobbrew.ai.models');
    }

    /**
     * @return array<string, string>
     */
    public static function efforts(): array
    {
        return config('jobbrew.ai.efforts');
    }

    public function modelLabel(): string
    {
        return self::models()[$this->model]['label'] ?? $this->model;
    }
}
