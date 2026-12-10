<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Offers, every place they were seen, and every full text received.
 * Nothing here is ever deleted: discarding an offer archives it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('offers', function (Blueprint $table) {
            $table->comment('Job offers, from every source, kept in full and never deleted.');
            $table->id()->comment('Primary key.');
            $table->foreignId('source_id')->comment('Source the offer was first received from.')->constrained();
            $table->string('external_id')->nullable()->comment('Identifier of the offer at its source (France Travail offer number, alert link identifier).');
            $table->text('url')->nullable()->comment('Original link, as received.');
            $table->text('canonical_url')->nullable()->comment('Original link without tracking parameters, used for deduplication.');
            $table->char('fingerprint', 64)->nullable()->comment('Hash of the normalised company, title and city, used for deduplication.');
            $table->string('text_hash', 64)->nullable()->comment('Fingerprint of the full text, used to detect near-identical reposts.');
            $table->string('title', 512)->comment('Job title.');
            $table->string('company')->nullable()->comment('Company name.');
            $table->string('location')->nullable()->comment('Place of work.');
            $table->string('contract_type', 64)->nullable()->comment('Contract type (CDI, CDD, freelance...).');
            $table->string('remote', 64)->nullable()->comment('Remote work, as stated (full, partial, none or free text).');
            $table->text('salary_text')->nullable()->comment('Salary as written in the offer.');
            $table->unsignedInteger('salary_min')->nullable()->comment('Minimum yearly gross salary in euros, when readable.');
            $table->unsignedInteger('salary_max')->nullable()->comment('Maximum yearly gross salary in euros, when readable.');
            $table->longText('description')->nullable()->comment('Most complete full text of the offer (copied from offer_texts).');
            $table->text('excerpt')->nullable()->comment('Excerpt given by an alert e-mail.');
            $table->longText('raw_payload')->nullable()->comment('Raw JSON returned by the France Travail API, byte for byte (text, not a JSON column, which would reorder keys).');
            $table->foreignId('alert_email_id')->nullable()->comment('Alert e-mail the offer was extracted from, if any.')->constrained();
            $table->timestamp('published_at')->nullable()->comment('Publication date announced by the source.');
            $table->timestamp('fetched_at')->nullable()->comment('Date JobBrew received the offer.');
            $table->timestamp('first_seen_at')->nullable()->comment('First time the offer was seen, all sources together.');
            $table->timestamp('last_seen_at')->nullable()->comment('Last time the offer was seen, all sources together.');
            $table->unsignedInteger('repost_count')->default(0)->comment('Number of reposts detected.');
            $table->string('completeness', 16)->comment('Whether the full text is known (App\Enums\OfferCompleteness): excerpt or full.');
            $table->string('verdict', 16)->nullable()->comment('Verdict (App\Enums\Verdict): yes, maybe, no, incomplete; empty until processed.');
            $table->text('verdict_reason')->nullable()->comment('Reason for the verdict: filter rule or two-sentence AI explanation.');
            $table->unsignedTinyInteger('score')->nullable()->comment('Score from 0 to 100, to sort offers of the same verdict.');
            $table->json('analysis')->nullable()->comment('AI analysis: requirements, levels, proofs, gaps, criteria (JSON).');
            $table->string('ai_prompt_version', 32)->nullable()->comment('Version of the prompt that produced the analysis.');
            $table->timestamp('archived_at')->nullable()->comment('Date the offer was discarded; archived offers are kept.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');

            $table->index(['source_id', 'external_id']);
            $table->index('fingerprint');
            $table->index(['verdict', 'published_at']);
        });

        Schema::create('offer_sightings', function (Blueprint $table) {
            $table->comment('Every time an already known offer is seen again: duplicate from another source, or repost.');
            $table->id()->comment('Primary key.');
            $table->foreignId('offer_id')->comment('Offer seen again.')->constrained();
            $table->foreignId('source_id')->comment('Source where it was seen.')->constrained();
            $table->string('external_id')->nullable()->comment('Identifier at that source.');
            $table->text('url')->nullable()->comment('Link at that source.');
            $table->string('kind', 16)->comment('Kind of sighting (App\Enums\SightingKind): duplicate or repost.');
            $table->timestamp('published_at')->nullable()->comment('Publication date announced at that source.');
            $table->timestamp('seen_at')->comment('Date JobBrew saw it.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('offer_texts', function (Blueprint $table) {
            $table->comment('Full texts of an offer, one row per text received; a new text never replaces an older one.');
            $table->id()->comment('Primary key.');
            $table->foreignId('offer_id')->comment('Offer the text belongs to.')->constrained();
            $table->string('source', 16)->comment('Origin of the text (App\Enums\OfferTextSource): api, email or paste.');
            $table->longText('content')->comment('Full text, untouched.');
            $table->timestamp('captured_at')->comment('Date the text was received or pasted.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('offer_texts');
        Schema::dropIfExists('offer_sightings');
        Schema::dropIfExists('offers');
    }
};
