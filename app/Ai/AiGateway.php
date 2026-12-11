<?php

namespace App\Ai;

use App\Enums\AiCallStatus;
use App\Models\AiCall;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Throwable;

/**
 * Every AI call goes through here, whatever the driver (decision 0057):
 *
 * 1. Cache: a request already answered (same fingerprint) is not sent again.
 * 2. The driver must be configured, Claude must not have asked to wait, and the
 *    daily cap or monthly budget must not be reached: otherwise nothing is sent
 *    and the work stays pending (AiUnavailable).
 * 3. The call is written to ai_calls before it is sent ("running"), under a
 *    lock, so two workers cannot both pass the last unit of the cap.
 * 4. The answer is kept in full with its tokens, cost and duration; an error is
 *    kept with whatever text came back.
 * 5. A limit or a pause that stops the calls raises AiLimitReached: Emmanuel
 *    is told by a notification (decision 0063).
 */
final class AiGateway
{
    /** Key of the pause decided when Claude asks to wait (usage limit of the subscription, rate limit). */
    public const string PAUSE_KEY = 'jobbrew:ai:paused-until';

    /** Minutes without any call after Claude asked to wait. */
    public const int PAUSE_MINUTES = 30;

    public function __construct(
        private readonly AiClients $clients,
        private readonly AiLimits $limits,
    ) {}

    /**
     * @throws AiUnavailable when nothing can be sent for now
     * @throws AiCallFailed when the call gives no usable answer
     */
    public function send(AiRequest $request, int $attempt = 1, bool $reuse = true, ?AiSettings $settings = null): AiResult
    {
        try {
            return $this->sendOrRefuse($request, $attempt, $reuse, $settings);
        } catch (AiUnavailable $exception) {
            // Daily cap, monthly budget or pause: Emmanuel is told (decision 0063).
            if ($exception->isTemporary()) {
                AiLimitReached::dispatch($exception->reason, $exception->getMessage());
            }

            throw $exception;
        }
    }

    /**
     * @throws AiUnavailable
     * @throws AiCallFailed
     */
    private function sendOrRefuse(AiRequest $request, int $attempt, bool $reuse, ?AiSettings $settings): AiResult
    {
        $settings ??= AiSettings::current();
        $hash = $request->fingerprint($settings->model, $settings->effort);

        if ($reuse) {
            $previous = AiCall::query()
                ->where('purpose', $request->purpose)
                ->where('input_hash', $hash)
                ->where('status', AiCallStatus::Succeeded)
                ->latest('id')
                ->first();
            $data = JsonText::decodeObject($previous?->response);

            if ($previous !== null && $data !== null) {
                return new AiResult($previous, $data, fromCache: true);
            }
        }

        $client = $this->clients->for($settings->driver);

        if (! $client->isConfigured()) {
            throw new AiUnavailable(AiUnavailable::NOT_CONFIGURED, AiAvailability::notConfigured($settings->driver));
        }

        $pausedUntil = Cache::get(self::PAUSE_KEY);

        if (is_string($pausedUntil) && now()->lt($pausedUntil)) {
            throw new AiUnavailable(AiUnavailable::RATE_LIMITED, 'Claude a demandé d\'attendre : pas de nouvel appel avant '.now()->parse($pausedUntil)->format('H:i').'.');
        }

        $call = Cache::lock('jobbrew:ai:limits', 30)->block(30, function () use ($request, $settings, $hash, $attempt): AiCall {
            $this->limits->check($settings);

            return AiCall::query()->create([
                'purpose' => $request->purpose,
                'status' => AiCallStatus::Running,
                'attempt' => $attempt,
                'offer_id' => $request->offerId,
                'alert_email_id' => $request->alertEmailId,
                'driver' => $settings->driver,
                'model' => $settings->model,
                'prompt_version' => $request->promptVersion,
                'effort' => $settings->effort,
                'input_hash' => $hash,
            ]);
        });

        $started = hrtime(true);

        try {
            $answer = $client->complete($request, $settings);
        } catch (AiUnavailable $exception) {
            Cache::put(self::PAUSE_KEY, now()->addMinutes(self::PAUSE_MINUTES)->toIso8601String(), now()->addMinutes(self::PAUSE_MINUTES));
            $this->close($call, $started, AiCallStatus::Failed, $exception->getMessage());

            throw $exception;
        } catch (AiCallFailed $exception) {
            $this->close($call, $started, AiCallStatus::Failed, $exception->getMessage(), $exception->raw);

            throw $exception;
        } catch (Throwable $exception) {
            $this->close($call, $started, AiCallStatus::Failed, Str::limit($exception->getMessage(), 2000));

            throw new AiCallFailed('Appel à Claude interrompu : '.Str::limit($exception->getMessage(), 500), previous: $exception);
        }

        $cost = AiPricing::cost($answer, $settings->model);

        $call->update([
            'status' => AiCallStatus::Succeeded,
            'model' => $answer->model,
            'input_tokens' => $answer->inputTokens,
            'output_tokens' => $answer->outputTokens,
            'cache_read_tokens' => $answer->cacheReadTokens,
            'cache_write_tokens' => $answer->cacheWriteTokens,
            'cost_usd' => $cost['usd'],
            'cost_eur' => $cost['eur'],
            'duration_ms' => self::elapsed($started),
            'response' => $answer->raw,
            'finished_at' => now(),
        ]);

        return new AiResult($call, $answer->data);
    }

    /**
     * Marks an answer as unusable after the fact: outside the schema or the rules.
     */
    public function reject(AiCall $call, string $reason): void
    {
        $call->update(['status' => AiCallStatus::Invalid, 'error' => $reason]);
    }

    private function close(AiCall $call, int $started, AiCallStatus $status, string $error, ?string $raw = null): void
    {
        $call->update([
            'status' => $status,
            'error' => $error,
            'response' => $raw,
            'duration_ms' => self::elapsed($started),
            'finished_at' => now(),
        ]);
    }

    private static function elapsed(int $started): int
    {
        return (int) round((hrtime(true) - $started) / 1_000_000);
    }
}
