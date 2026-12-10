<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Runs of the robot (step 4) and application settings (steps 4 to 6).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('runs', function (Blueprint $table) {
            $table->comment('Runs of the robot: each one fetches every source since the last successful run.');
            $table->id()->comment('Primary key.');
            $table->string('trigger', 16)->comment('What started the run (App\Enums\RunTrigger): scheduled, catch_up or manual.');
            $table->timestamp('started_at')->comment('Start date.');
            $table->timestamp('finished_at')->nullable()->comment('End date; empty while running.');
            $table->string('status', 16)->comment('Outcome (App\Enums\RunStatus): running, succeeded, partial or failed.');
            $table->timestamp('since')->nullable()->comment('Date of the last successful run, used as the start of the search period.');
            $table->json('counts')->nullable()->comment('Counters per source: received, new, duplicates, filtered (JSON).');
            $table->json('errors')->nullable()->comment('Errors met during the run (JSON).');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('settings', function (Blueprint $table) {
            $table->comment('Application settings, one JSON value per key: run times, notification channel, quiet hours, AI driver and model, budget, daily cap, recycled offer thresholds.');
            $table->id()->comment('Primary key.');
            $table->string('key', 64)->unique()->comment('Setting name, in English.');
            $table->json('value')->comment('Setting value (JSON).');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('settings');
        Schema::dropIfExists('runs');
    }
};
