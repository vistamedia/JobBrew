<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * AI calls log, response dossiers and their letter versions (steps 5 and 7).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ai_calls', function (Blueprint $table) {
            $table->comment('Log of every AI call, with its tokens, estimated cost and duration.');
            $table->id()->comment('Primary key.');
            $table->string('purpose', 32)->comment('Task: offer analysis, response dossier, letter regeneration.');
            $table->foreignId('offer_id')->nullable()->comment('Offer concerned, if any.')->constrained();
            $table->string('driver', 32)->comment('Driver used (App\Enums\AiDriver): claude_code or anthropic_api.');
            $table->string('model', 64)->comment('Model identifier.');
            $table->unsignedInteger('input_tokens')->nullable()->comment('Input tokens.');
            $table->unsignedInteger('output_tokens')->nullable()->comment('Output tokens.');
            $table->decimal('cost_eur', 10, 4)->nullable()->comment('Estimated cost in euros.');
            $table->unsignedInteger('duration_ms')->nullable()->comment('Duration of the call in milliseconds.');
            $table->timestamp('created_at')->useCurrent()->comment('Date of the call.');
        });

        Schema::create('response_dossiers', function (Blueprint $table) {
            $table->comment('Response dossiers: reading of the offer, arguments, weaknesses and recommendation.');
            $table->id()->comment('Primary key.');
            $table->foreignId('offer_id')->comment('Offer the dossier answers.')->constrained();
            $table->json('reading')->comment('Reading of the offer: written and implied expectations, probable reader (JSON).');
            $table->json('arguments')->comment('Four to six arguments, each tied to a requirement and a quoted proof, with its strength (JSON).');
            $table->json('weaknesses')->comment('Gaps, with a possible answer or the advice not to raise them (JSON).');
            $table->text('recommendation')->comment('Recommended letter version and why.');
            $table->foreignId('recommended_cv_version_id')->nullable()->comment('CV version recommended for this offer.')->constrained('cv_versions')->nullOnDelete();
            $table->foreignId('ai_call_id')->nullable()->comment('AI call that produced the dossier.')->constrained()->nullOnDelete();
            $table->timestamp('created_at')->useCurrent()->comment('Date the dossier was prepared.');
        });

        Schema::create('letter_versions', function (Blueprint $table) {
            $table->comment('Cover letter versions of a dossier, each built on a different angle; every version is kept.');
            $table->id()->comment('Primary key.');
            $table->foreignId('response_dossier_id')->comment('Dossier the version belongs to.')->constrained();
            $table->string('angle')->comment('Angle of the letter (e.g. PHP expertise, project management).');
            $table->text('body')->comment('Letter as generated.');
            $table->text('edited_body')->nullable()->comment('Letter as edited by Emmanuel, if edited.');
            $table->json('highlighted_arguments')->nullable()->comment('Arguments the letter puts forward (JSON).');
            $table->json('pros')->comment('Advantages of this version (JSON list).');
            $table->json('cons')->comment('Drawbacks of this version (JSON list).');
            $table->string('target_reader')->nullable()->comment('Reader this version works best for.');
            $table->text('instruction')->nullable()->comment('Instruction given to regenerate this version ("shorter"...).');
            $table->boolean('chosen')->default(false)->comment('Whether Emmanuel chose this version.');
            $table->timestamp('created_at')->nullable()->comment('Date the version was generated.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date (edition, choice).');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('letter_versions');
        Schema::dropIfExists('response_dossiers');
        Schema::dropIfExists('ai_calls');
    }
};
