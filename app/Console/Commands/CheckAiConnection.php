<?php

namespace App\Console\Commands;

use App\Ai\AiCallFailed;
use App\Ai\AiGateway;
use App\Ai\AiRequest;
use App\Ai\AiSettings;
use App\Ai\AiUnavailable;
use App\Analysis\PromptTemplate;
use App\Enums\AiDriver;
use App\Enums\AiPurpose;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

/**
 * Sends one short request, without any personal data, through the driver of
 * the settings (or the one given), to check the token or the key: "make
 * artisan c=ai:check". The call is logged and counts toward the limits.
 */
#[Signature('ai:check {--driver= : claude_code or anthropic_api; the driver of the settings by default}')]
#[Description('Check the connection of the AI driver with one short request')]
final class CheckAiConnection extends Command
{
    public function handle(AiGateway $gateway): int
    {
        $settings = AiSettings::current();
        $driver = $this->option('driver') === null ? $settings->driver : AiDriver::tryFrom((string) $this->option('driver'));

        if ($driver === null) {
            $this->error('Pilote inconnu : claude_code ou anthropic_api.');

            return self::FAILURE;
        }

        $settings = new AiSettings($driver, $settings->model, $settings->effort, $settings->monthlyBudgetEur, $settings->dailyCallCap);
        $template = PromptTemplate::load('connection-check');

        $this->line("Pilote : {$driver->getLabel()} · modèle : {$settings->model} · effort : {$settings->effort}");

        try {
            $result = $gateway->send(new AiRequest(
                purpose: AiPurpose::ConnectionCheck,
                system: $template->render(),
                prompt: 'Essai de connexion de JobBrew du '.now()->format('d/m/Y à H:i:s').'.',
                schema: $template->schema,
                promptVersion: $template->version,
            ), reuse: false, settings: $settings);
        } catch (AiUnavailable|AiCallFailed $exception) {
            $this->error($exception->getMessage());

            return self::FAILURE;
        }

        $call = $result->call;
        $this->info('Réponse : '.($result->data['message'] ?? json_encode($result->data, JSON_UNESCAPED_UNICODE)));
        $this->line(sprintf(
            'Modèle : %s · %s jetons en entrée, %s en sortie · %s ms · coût estimé %s €',
            $call->model,
            $call->input_tokens ?? '?',
            $call->output_tokens ?? '?',
            $call->duration_ms ?? '?',
            $call->cost_eur ?? '?',
        ));

        return self::SUCCESS;
    }
}
