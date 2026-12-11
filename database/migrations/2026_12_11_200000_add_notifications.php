<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/*
 * Notifications (step 6): every message sent to Emmanuel through the notify
 * webhook of n8n, kept with what each channel answered (decision 0062); the
 * date each run summary was decided (decision 0063); the notification settings
 * (decision 0061).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('outgoing_notifications', function (Blueprint $table) {
            $table->comment('Notifications sent to Emmanuel through the notify webhook of n8n: new "Oui" offers, run summaries, follow-ups, AI limits, tests; kept with the answer of each channel.');
            $table->id()->comment('Primary key.');
            $table->string('kind', 16)->comment('Kind (App\Enums\NotificationKind): offer_alert, run_summary, follow_ups, ai_limit or test.');
            $table->string('dedupe_key', 120)->unique()->comment('Makes the notification unique: one alert per offer, one summary per run, one follow-up list per day, one AI limit notice per day or month.');
            $table->foreignId('offer_id')->nullable()->comment('Offer of an alert.')->constrained();
            $table->foreignId('run_id')->nullable()->comment('Run of a summary.')->constrained();
            $table->string('title')->comment('Title: e-mail subject, ntfy title, first line on Telegram.');
            $table->json('message')->comment('Message built by Laravel (App\Notifications\Message): lines, offers, links (JSON); rendered for each channel when sent.');
            $table->json('channels')->comment('Channels used for the last sending (email, telegram, ntfy), read in the settings at that time.');
            $table->string('status', 16)->comment('Delivery state (App\Enums\NotificationStatus): pending, held (quiet hours), sent, partial or failed.');
            $table->json('results')->nullable()->comment('Answer of n8n for each channel: {"email": {"ok": true}, "ntfy": {"ok": false, "error": "..."}} (JSON).');
            $table->unsignedSmallInteger('attempts')->default(0)->comment('Calls to the notify webhook.');
            $table->text('error')->nullable()->comment('Why n8n could not be reached, or why channels failed.');
            $table->timestamp('sent_at')->nullable()->comment('Date n8n delivered it on at least one channel.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');

            $table->index(['status', 'created_at']);
            $table->index(['kind', 'created_at']);
        });

        Schema::table('runs', function (Blueprint $table) {
            $table->timestamp('summarized_at')->nullable()->after('finished_at')->comment('Date the run summary was decided: sent if the run brought news in "Oui", "Peut-être" or "À compléter", skipped otherwise (decision 0063).');
        });

        // Runs finished before this step get no summary.
        DB::table('runs')->whereNotNull('finished_at')->update(['summarized_at' => DB::raw('finished_at')]);

        $now = now();
        $settings = [
            'notification_channels' => ['email'],
            'notification_email' => '',
            'telegram_chat_id' => '',
            'ntfy_server' => 'https://ntfy.sh',
            // The topic is the password of a public ntfy server: long and random (decision 0061).
            'ntfy_topic' => 'jobbrew-'.Str::lower(Str::random(20)),
            'quiet_hours_start' => '21:00',
            'quiet_hours_end' => '07:00',
        ];

        foreach ($settings as $key => $value) {
            DB::table('settings')->insertOrIgnore(['key' => $key, 'value' => json_encode($value), 'created_at' => $now, 'updated_at' => $now]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->whereIn('key', ['notification_channels', 'notification_email', 'telegram_chat_id', 'ntfy_server', 'ntfy_topic', 'quiet_hours_start', 'quiet_hours_end'])->delete();

        Schema::table('runs', function (Blueprint $table) {
            $table->dropColumn('summarized_at');
        });

        Schema::dropIfExists('outgoing_notifications');
    }
};
