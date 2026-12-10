<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The master profile lives in the database: sorting and writing rules read
 * these tables, never hard-coded values. Every change keeps the previous
 * version in profile_revisions (decision 0029).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('skills', function (Blueprint $table) {
            $table->comment('Skills of the master profile, with their level and proof.');
            $table->id()->comment('Primary key.');
            $table->string('name')->comment('Skill name.');
            $table->string('level', 16)->comment('Level (App\Enums\SkillLevel): beginner, intermediate, advanced or expert.');
            $table->text('proof')->nullable()->comment('Proof of the level, quoted by the analysis and the letters.');
            $table->unsignedSmallInteger('position')->comment('Display order.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('experiences', function (Blueprint $table) {
            $table->comment('Professional experiences of the master profile, with their achievements.');
            $table->id()->comment('Primary key.');
            $table->string('period')->comment('Period, as written (e.g. 2019 – 2022).');
            $table->string('role')->comment('Job held.');
            $table->string('organisation')->comment('Employer or client.');
            $table->json('achievements')->comment('Achievements and proofs (JSON list of sentences).');
            $table->unsignedSmallInteger('position')->comment('Display order.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('profile_settings', function (Blueprint $table) {
            $table->comment('Criteria and texts of the master profile, one JSON value per key (places, contracts, salary, filters, pitch, writing rules, forbidden terms...).');
            $table->id()->comment('Primary key.');
            $table->string('key', 64)->unique()->comment('Setting name, in English (e.g. salary, exclusion_filters, forbidden_terms).');
            $table->json('value')->comment('Setting value (JSON), as imported or edited in Filament.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('cv_versions', function (Blueprint $table) {
            $table->comment('Versions of the CV (developer, SME, ATS) and the roles each one targets.');
            $table->id()->comment('Primary key.');
            $table->string('key', 32)->unique()->comment('Stable identifier used by the profile and the recommendations (e.g. developer, sme, ats).');
            $table->string('name')->comment('Name shown in Filament.');
            $table->string('title')->nullable()->comment('Title printed at the top of this CV.');
            $table->text('audience')->nullable()->comment('Who this version is meant for.');
            $table->string('file_path')->nullable()->comment('PDF file, relative to storage/app/private (never versioned).');
            $table->json('target_roles')->nullable()->comment('Roles this version targets (JSON list).');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('profile_revisions', function (Blueprint $table) {
            $table->comment('History of the master profile: the previous version of every changed or deleted item.');
            $table->id()->comment('Primary key.');
            $table->string('subject_type', 64)->comment('Changed model class (skill, experience, profile setting, CV version).');
            $table->unsignedBigInteger('subject_id')->comment('Identifier of the changed item.');
            $table->string('subject_label')->comment('Readable name of the item at the time of the change.');
            $table->string('event', 16)->comment('Kind of change (App\Enums\RevisionEvent): updated or deleted.');
            $table->json('old_values')->comment('Values before the change (JSON).');
            $table->json('new_values')->nullable()->comment('Values after the change (JSON); empty for a deletion.');
            $table->timestamp('created_at')->useCurrent()->comment('Date of the change.');

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('profile_revisions');
        Schema::dropIfExists('cv_versions');
        Schema::dropIfExists('profile_settings');
        Schema::dropIfExists('experiences');
        Schema::dropIfExists('skills');
    }
};
