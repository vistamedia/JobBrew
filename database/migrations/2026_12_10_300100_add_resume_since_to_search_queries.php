<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A France Travail search stopped by the cap of requests per run resumes at
 * the next run, back to this date, through pages already seen (decision 0045).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('search_queries', function (Blueprint $table) {
            $table->timestamp('resume_since')->nullable()->after('domain')->comment('Set when a run stopped this search at the cap of requests: the next run reads the result pages back to this date, known offers included; empty once the search was read to the end.');
        });
    }

    public function down(): void
    {
        Schema::table('search_queries', function (Blueprint $table) {
            $table->dropColumn('resume_since');
        });
    }
};
