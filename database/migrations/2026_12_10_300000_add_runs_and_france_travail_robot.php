<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Runs (step 4): run times and days in the settings (decision 0046), links of a
 * run to n8n and to the run it retries, the France Travail robot (decision 0045):
 * offers seen in the result pages, format and outcome of each payload, and the
 * searches of the specification.
 */
return new class extends Migration
{
    /** Default run times and days (ISO-8601: 1 = Monday), changed in the "Paramètres" screen. */
    private const array SETTINGS = [
        'run_times' => ['07:30', '10:30', '13:30', '16:30', '19:30'],
        'run_days' => [1, 2, 3, 4, 5, 6],
    ];

    /** Keywords of the specification, looked for in the title, the excerpt, then the full text. */
    private const array KEYWORDS = ['PHP', 'Laravel', 'Joomla', 'Symfony', 'développeur web', 'chef de projet technique', 'lead developer'];

    /**
     * Broad title words: an offer whose title holds one is read to look for the keywords in its full text.
     * Kept short: on a first run, "chef de projet", "lead" or "développement" led to no offer in 70 reads.
     */
    private const array TITLE_WORDS = ['développeur', 'développeuse', 'developer', 'dev', 'full stack', 'fullstack', 'back end', 'backend', 'web'];

    public function up(): void
    {
        Schema::table('search_queries', function (Blueprint $table) {
            $table->string('location_code', 16)->nullable()->comment('Place code of the France Travail search: INSEE code of a commune (75056) or department code followed by D (13D).')->change();
            $table->string('domain', 8)->default('M18')->after('contracts')->comment('Professional domain of the France Travail search (M18: computing and telecoms); the robot never searches by keywords (decision 0045).');
            $table->json('title_words')->nullable()->after('keywords')->comment('Broad title words (JSON list): an offer whose title holds one is read to look for the keywords in its full text.');
        });

        Schema::table('runs', function (Blueprint $table) {
            $table->string('n8n_execution_id', 32)->nullable()->after('trigger')->comment('Identifier of the n8n execution that performed the run.');
            $table->foreignId('retry_of_id')->nullable()->after('n8n_execution_id')->comment('Failed or partial run that this run retries, from the "Passages" screen.')->constrained('runs');
            $table->index(['status', 'started_at']);
        });

        Schema::create('search_results', function (Blueprint $table) {
            $table->comment('Offers seen in the France Travail result pages read by the robot (decision 0045): one row per offer, with why its full page was read or not.');
            $table->id()->comment('Primary key.');
            $table->foreignId('source_id')->comment('Source of the result page (France Travail).')->constrained();
            $table->foreignId('search_query_id')->nullable()->comment('Search whose result page listed the offer first.')->constrained();
            $table->string('external_id', 32)->comment('Offer number at France Travail.');
            $table->string('title')->comment('Title, as listed.');
            $table->string('company')->nullable()->comment('Company, as listed; empty when hidden.');
            $table->string('location')->nullable()->comment('Place, as listed (e.g. "75 - Paris 1er Arrondissement").');
            $table->string('contract', 64)->nullable()->comment('Contract, as listed.');
            $table->text('excerpt')->nullable()->comment('Start of the description, as listed.');
            $table->string('published_label', 64)->nullable()->comment('Publication date, as listed ("Publié hier").');
            $table->date('published_on')->nullable()->comment('Publication day computed from the label.');
            $table->string('decision', 24)->comment('What the robot did with the offer (App\Robot\ListingDecision): fetched_keyword, fetched_title, fetched_alert, skipped_known, skipped_filter, skipped_no_keyword or skipped_cap.');
            $table->string('reason', 255)->comment('The same, in French, with the keyword, title word, filter or offer concerned.');
            $table->foreignId('first_run_id')->nullable()->comment('Run that saw the offer first.')->constrained('runs');
            $table->timestamp('first_seen_at')->comment('Date the offer was first listed.');
            $table->timestamp('last_seen_at')->comment('Date the offer was last listed.');
            $table->timestamp('fetched_at')->nullable()->comment('Date its full page was requested; empty when skipped.');
            $table->text('error')->nullable()->comment('Error met while reading its full page, if any.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');

            $table->unique(['source_id', 'external_id']);
        });

        Schema::table('offer_payloads', function (Blueprint $table) {
            $table->string('format', 8)->default('api')->after('external_id')->comment('Origin of the payload: api (API "Offres d\'emploi", decision 0037) or web (JSON loaded by the offer page of the site, decision 0045).');
            $table->foreignId('search_result_id')->nullable()->after('run_id')->comment('Result of the robot that led to this payload (web format).')->constrained();
            $table->string('outcome', 16)->nullable()->after('processed_at')->comment('What the processing did: created, filtered (created, then excluded by a filter), duplicate, repost, seen_again, or out_of_scope (no keyword in the full text).');
        });

        Schema::table('offer_texts', function (Blueprint $table) {
            $table->string('source', 16)->comment('Origin of the text (App\Enums\OfferTextSource): api, web (site of France Travail), email or paste.')->change();
        });

        Schema::table('alert_emails', function (Blueprint $table) {
            $table->json('outcomes')->nullable()->after('offers_found')->comment('Number of offers of the e-mail per processing outcome: created, filtered, duplicate, repost, seen_again (JSON).');
        });

        $now = now();

        foreach (self::SETTINGS as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }

        // Searches created before this migration get the broad title words.
        DB::table('search_queries')->whereNull('title_words')->update(['title_words' => json_encode(self::TITLE_WORDS, JSON_UNESCAPED_UNICODE)]);

        // The searches of the specification, only in a database that has none yet.
        if (DB::table('search_queries')->doesntExist()) {
            foreach ([['Paris', '75056', 10], ['Bouches-du-Rhône', '13D', null]] as [$location, $code, $radius]) {
                DB::table('search_queries')->insert([
                    'keywords' => json_encode(self::KEYWORDS, JSON_UNESCAPED_UNICODE),
                    'title_words' => json_encode(self::TITLE_WORDS, JSON_UNESCAPED_UNICODE),
                    'location' => $location,
                    'location_code' => $code,
                    'radius_km' => $radius,
                    'contracts' => json_encode(['CDI', 'CDD']),
                    'domain' => 'M18',
                    'active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', array_keys(self::SETTINGS))->delete();

        Schema::table('alert_emails', function (Blueprint $table) {
            $table->dropColumn('outcomes');
        });

        Schema::table('offer_payloads', function (Blueprint $table) {
            $table->dropConstrainedForeignId('search_result_id');
            $table->dropColumn(['format', 'outcome']);
        });

        Schema::table('offer_texts', function (Blueprint $table) {
            $table->string('source', 16)->comment('Origin of the text (App\Enums\OfferTextSource): api, email or paste.')->change();
        });

        Schema::dropIfExists('search_results');

        Schema::table('runs', function (Blueprint $table) {
            $table->dropIndex(['status', 'started_at']);
            $table->dropConstrainedForeignId('retry_of_id');
            $table->dropColumn('n8n_execution_id');
        });

        Schema::table('search_queries', function (Blueprint $table) {
            $table->dropColumn(['domain', 'title_words']);
            $table->string('location_code', 16)->nullable()->comment('Place code expected by the France Travail API (INSEE commune or department code).')->change();
        });
    }
};
