<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * AI analysis (step 5): every call kept in full in ai_calls, with the
 * fingerprint of its request (one analysis per request, decision 0057); the
 * analysis state of the offers ("Analyse en échec"); the source of the alert
 * e-mails of an unknown platform, read by the AI fallback (decision 0059); the
 * AI settings: driver, model, effort, monthly budget and daily cap.
 */
return new class extends Migration
{
    /** Default AI settings, changed in the "Paramètres" screen (decisions 0053 and 0057). */
    private const array SETTINGS = [
        'ai_driver' => 'claude_code',
        'ai_model' => 'claude-opus-5-5',
        'ai_effort' => 'medium',
        'ai_monthly_budget_eur' => 20,
        'ai_daily_call_cap' => 40,
    ];

    public function up(): void
    {
        Schema::table('ai_calls', function (Blueprint $table) {
            $table->foreignId('alert_email_id')->nullable()->after('offer_id')->comment('Alert e-mail read by the AI fallback, if any.')->constrained();
            $table->string('status', 16)->default('succeeded')->after('purpose')->comment('Outcome (App\Enums\AiCallStatus): running, succeeded, invalid (answer outside the schema or the rules) or failed (error, refusal, timeout).');
            $table->unsignedTinyInteger('attempt')->default(1)->after('status')->comment('Attempt number for the same task: 2 after an invalid answer.');
            $table->string('prompt_version', 32)->nullable()->after('model')->comment('Version of the prompt sent (resources/prompts).');
            $table->string('effort', 16)->nullable()->after('prompt_version')->comment('Effort level asked of the model (low, medium, high...).');
            $table->char('input_hash', 64)->nullable()->after('effort')->comment('SHA-256 of the whole request (driver excluded): a request already answered is not sent again.');
            $table->unsignedInteger('cache_read_tokens')->nullable()->after('output_tokens')->comment('Input tokens read from the prompt cache.');
            $table->unsignedInteger('cache_write_tokens')->nullable()->after('cache_read_tokens')->comment('Input tokens written to the prompt cache.');
            $table->decimal('cost_usd', 10, 4)->nullable()->after('cache_write_tokens')->comment('Estimated cost in US dollars, at the public price of the model.');
            $table->longText('response')->nullable()->after('duration_ms')->comment('Answer of the model, as received, never truncated (JSON text).');
            $table->text('error')->nullable()->after('response')->comment('Error, refusal or validation messages, if any.');
            $table->timestamp('finished_at')->nullable()->after('created_at')->comment('End of the call; empty while running.');

            $table->index(['purpose', 'input_hash']);
            $table->index(['driver', 'created_at']);
        });

        Schema::table('ai_calls', function (Blueprint $table) {
            $table->string('purpose', 32)->comment('Task (App\Enums\AiPurpose): offer_analysis, alert_extraction; response dossiers at step 7.')->change();
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->string('analysis_status', 16)->nullable()->after('analysis')->comment('AI analysis state (App\Enums\AnalysisStatus): pending, done or failed; empty when no analysis is due (filtered offer, excerpt).');
            $table->text('analysis_error')->nullable()->after('analysis_status')->comment('Why the last analysis failed, shown on the offer page.');
            $table->foreignId('analysis_ai_call_id')->nullable()->after('analysis_error')->comment('AI call whose answer gave the current analysis.')->constrained('ai_calls')->nullOnDelete();
            $table->timestamp('analyzed_at')->nullable()->after('analysis_ai_call_id')->comment('Date of the current analysis.');

            $table->index('analysis_status');
        });

        Schema::table('alert_emails', function (Blueprint $table) {
            $table->string('parser', 32)->nullable()->comment('Parser that read it: linkedin, freework, or ai (AI fallback for an unknown format, decision 0059); empty while waiting.')->change();
        });

        Schema::table('sources', function (Blueprint $table) {
            $table->string('type', 32)->comment('Source type (App\Enums\SourceType): france_travail, gmail_linkedin, gmail_wttj, gmail_freework, gmail_other, manual.')->change();
        });

        $now = now();

        DB::table('sources')->insertOrIgnore([
            'name' => 'Autres alertes e-mail',
            'type' => 'gmail_other',
            'active' => true,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }

        // Full offers that passed the filters before this step wait for their analysis.
        DB::table('offers')
            ->whereNull('verdict')
            ->where('completeness', 'full')
            ->update(['analysis_status' => 'pending']);
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();

        Schema::table('offers', function (Blueprint $table) {
            $table->dropIndex(['analysis_status']);
            $table->dropConstrainedForeignId('analysis_ai_call_id');
            $table->dropColumn(['analysis_status', 'analysis_error', 'analyzed_at']);
        });

        Schema::table('ai_calls', function (Blueprint $table) {
            $table->dropIndex(['purpose', 'input_hash']);
            $table->dropIndex(['driver', 'created_at']);
            $table->dropConstrainedForeignId('alert_email_id');
            $table->dropColumn(['status', 'attempt', 'prompt_version', 'effort', 'input_hash', 'cache_read_tokens', 'cache_write_tokens', 'cost_usd', 'response', 'error', 'finished_at']);
        });

        // The gmail_other source keeps its offers, if any: it is not deleted.
    }
};
