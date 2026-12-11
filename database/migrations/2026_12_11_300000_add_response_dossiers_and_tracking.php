<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Response dossiers and application follow-up (step 7): the state of the
 * dossier work of an offer (decision 0067), what the dossier and its letter
 * versions keep besides the columns of the specification (decisions 0066 and
 * 0068), and the history of every application (decision 0069).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('offers', function (Blueprint $table) {
            $table->string('dossier_status', 16)->nullable()->after('analyzed_at')->comment('Response dossier work (App\Enums\DossierStatus): pending while Claude prepares a dossier or a letter version, failed; empty otherwise (decision 0067).');
            $table->json('dossier_task')->nullable()->after('dossier_status')->comment('Dossier work in progress or failed: {"kind": "prepare"} or {"kind": "regenerate", "letter_version_id": 12, "instruction": "..."} (JSON).');
            $table->text('dossier_error')->nullable()->after('dossier_task')->comment('Why the dossier work failed.');
        });

        Schema::table('response_dossiers', function (Blueprint $table) {
            $table->text('cv_recommendation')->nullable()->after('recommended_cv_version_id')->comment('Why this CV version is recommended.');
            $table->json('warnings')->nullable()->after('cv_recommendation')->comment('Quotes of the offer that could not be found and were dropped (JSON list).');
        });

        Schema::table('letter_versions', function (Blueprint $table) {
            $table->text('offer_quote')->nullable()->after('target_reader')->comment('Passage of the offer the precise sentence of the letter relies on, checked in the offer text.');
            $table->foreignId('based_on_id')->nullable()->after('instruction')->comment('Version this one was regenerated from, with the instruction.')->constrained('letter_versions')->nullOnDelete();
            $table->foreignId('ai_call_id')->nullable()->after('based_on_id')->comment('AI call that wrote this version (a regenerated one; the others share the call of their dossier).')->constrained()->nullOnDelete();
        });

        // Created after letter_versions exists: the dossier points to the letter it recommends.
        Schema::table('response_dossiers', function (Blueprint $table) {
            $table->foreignId('recommended_letter_version_id')->nullable()->after('recommendation')->comment('Letter version recommended, explained by recommendation.')->constrained('letter_versions')->nullOnDelete();
        });

        Schema::create('application_events', function (Blueprint $table) {
            $table->comment('History of an application: each status change with its date; the CSV export of the démarches reads it (decisions 0069 and 0070).');
            $table->id()->comment('Primary key.');
            $table->foreignId('application_id')->comment('Application concerned.')->constrained();
            $table->string('status', 16)->comment('Status reached (App\Enums\ApplicationStatus).');
            $table->timestamp('occurred_at')->comment('Date of the change, as Emmanuel gave it (the sending, the follow-up, the interview...).');
            $table->text('note')->nullable()->comment('Optional note on this change.');
            $table->timestamp('created_at')->nullable()->comment('Date the change was recorded.');

            $table->index(['status', 'occurred_at']);
        });

        // History of the applications already there: their creation, and their sending if it is dated.
        $now = now();

        foreach (DB::table('applications')->orderBy('id')->get() as $application) {
            $created = $application->created_at ?? $now;
            $events = [['status' => 'to_validate', 'occurred_at' => $created]];

            if ($application->validated_at !== null) {
                $events[] = ['status' => 'validated', 'occurred_at' => $application->validated_at];
            }

            if ($application->sent_at !== null) {
                $events[] = ['status' => 'sent', 'occurred_at' => $application->sent_at];
            }

            if (! in_array($application->status, ['to_validate', 'validated', 'sent'], true)) {
                $events[] = ['status' => $application->status, 'occurred_at' => $application->updated_at ?? $now];
            }

            foreach ($events as $event) {
                DB::table('application_events')->insert([...$event, 'application_id' => $application->id, 'created_at' => $now]);
            }
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('application_events');

        Schema::table('response_dossiers', function (Blueprint $table) {
            $table->dropConstrainedForeignId('recommended_letter_version_id');
            $table->dropColumn(['cv_recommendation', 'warnings']);
        });

        Schema::table('letter_versions', function (Blueprint $table) {
            $table->dropConstrainedForeignId('based_on_id');
            $table->dropConstrainedForeignId('ai_call_id');
            $table->dropColumn('offer_quote');
        });

        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn(['dossier_status', 'dossier_task', 'dossier_error']);
        });
    }
};
