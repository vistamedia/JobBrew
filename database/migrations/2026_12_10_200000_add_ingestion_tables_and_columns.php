<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Ingestion (step 3): raw France Travail offers kept byte for byte before any
 * processing (decision 0037), processing state of the alert e-mails, filter
 * and place columns on the offers, and the repost thresholds (decision 0040).
 */
return new class extends Migration
{
    /** Default repost and recycled offer thresholds, changed in the "Paramètres" screen. */
    private const array SETTINGS = [
        'repost_similarity_threshold' => 90,
        'recycled_offer_days' => 60,
        'recycled_offer_reposts' => 3,
    ];

    public function up(): void
    {
        Schema::create('offer_payloads', function (Blueprint $table) {
            $table->comment('Offers received from the France Travail API, one row per distinct payload, byte for byte; never deleted.');
            $table->id()->comment('Primary key.');
            $table->foreignId('source_id')->comment('Source of the payload (France Travail).')->constrained();
            $table->string('external_id')->nullable()->comment('Offer identifier read in the payload ("id" field).');
            $table->longText('payload')->comment('JSON text of the offer exactly as the API returned it, byte for byte.');
            $table->char('payload_hash', 64)->unique()->comment('SHA-256 of the payload: receiving it again stores nothing new.');
            $table->foreignId('run_id')->nullable()->comment('Run that received it, when n8n gives one.')->constrained();
            $table->foreignId('offer_id')->nullable()->comment('Offer created or updated from this payload; empty until processed.')->constrained();
            $table->timestamp('received_at')->comment('Date the payload was received.');
            $table->timestamp('processed_at')->nullable()->comment('Date the payload was normalised, deduplicated and filtered; empty until then.');
            $table->text('error')->nullable()->comment('Last processing error, if any.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');

            $table->index(['source_id', 'external_id']);
        });

        Schema::table('alert_emails', function (Blueprint $table) {
            $table->foreignId('run_id')->nullable()->after('message_id')->comment('Run that received it, when n8n gives one.')->constrained();
            $table->string('parser', 32)->nullable()->after('parsed_at')->comment('Parser that read it (linkedin, freework); empty while the format is unknown and waits for the AI fallback (step 5).');
            $table->text('error')->nullable()->after('offers_found')->comment('Last processing error, if any.');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->decimal('latitude', 8, 5)->nullable()->after('location')->comment('Latitude of the place of work (France Travail, or the commune named in the place).');
            $table->decimal('longitude', 8, 5)->nullable()->after('latitude')->comment('Longitude of the place of work.');
            $table->string('filtered_by', 32)->nullable()->after('verdict_reason')->comment('Key of the exclusion filter behind a "no" verdict (profile setting exclusion_filters); empty otherwise.');
            $table->rawIndex('canonical_url(255)', 'offers_canonical_url_index');
        });

        Schema::table('offer_sightings', function (Blueprint $table) {
            $table->text('canonical_url')->nullable()->after('url')->comment('Link at that source without tracking parameters, used for deduplication.');
            $table->index(['source_id', 'external_id']);
            $table->rawIndex('canonical_url(255)', 'offer_sightings_canonical_url_index');
        });

        $now = now();

        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();

        Schema::table('offer_sightings', function (Blueprint $table) {
            $table->dropIndex('offer_sightings_canonical_url_index');
            $table->dropIndex(['source_id', 'external_id']);
            $table->dropColumn('canonical_url');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->dropIndex('offers_canonical_url_index');
            $table->dropColumn(['latitude', 'longitude', 'filtered_by']);
        });

        Schema::table('alert_emails', function (Blueprint $table) {
            $table->dropConstrainedForeignId('run_id');
            $table->dropColumn(['parser', 'error']);
        });

        Schema::dropIfExists('offer_payloads');
    }
};
