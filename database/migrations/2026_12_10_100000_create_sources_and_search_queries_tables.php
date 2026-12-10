<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Where offers come from. The five sources of the specification are reference
 * data: they are inserted here, so every database has them (decision 0032).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sources', function (Blueprint $table) {
            $table->comment('Origins of the offers: France Travail API, e-mail alerts per platform, manual entry.');
            $table->id()->comment('Primary key.');
            $table->string('name')->comment('Name shown in Filament.');
            $table->string('type', 32)->unique()->comment('Source type (App\Enums\SourceType): france_travail, gmail_linkedin, gmail_wttj, gmail_freework, manual.');
            $table->boolean('active')->default(true)->comment('Inactive sources are skipped by the runs.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        $now = now();

        DB::table('sources')->insert([
            ['name' => 'France Travail', 'type' => 'france_travail', 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Alertes LinkedIn', 'type' => 'gmail_linkedin', 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Alertes Welcome to the Jungle', 'type' => 'gmail_wttj', 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Alertes Free-Work', 'type' => 'gmail_freework', 'active' => true, 'created_at' => $now, 'updated_at' => $now],
            ['name' => 'Saisie manuelle', 'type' => 'manual', 'active' => true, 'created_at' => $now, 'updated_at' => $now],
        ]);

        Schema::create('search_queries', function (Blueprint $table) {
            $table->comment('France Travail searches, read by n8n at each run.');
            $table->id()->comment('Primary key.');
            $table->json('keywords')->comment('Keywords searched together (JSON list of strings).');
            $table->string('location')->comment('Place searched, as shown to the user (city or department).');
            $table->string('location_code', 16)->nullable()->comment('Place code expected by the France Travail API (INSEE commune or department code).');
            $table->unsignedSmallInteger('radius_km')->nullable()->comment('Search radius around the place, in kilometres.');
            $table->json('contracts')->comment('Contract types searched (JSON list, e.g. CDI, CDD).');
            $table->boolean('active')->default(true)->comment('Inactive searches are skipped by the runs.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('search_queries');
        Schema::dropIfExists('sources');
    }
};
