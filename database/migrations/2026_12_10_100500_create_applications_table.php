<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Applications follow-up. JobBrew never sends anything: "sent" means Emmanuel sent it himself.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('applications', function (Blueprint $table) {
            $table->comment('Application follow-up, one per offer; JobBrew records, Emmanuel sends.');
            $table->id()->comment('Primary key.');
            $table->foreignId('offer_id')->unique()->comment('Offer applied to.')->constrained();
            $table->foreignId('cv_version_id')->nullable()->comment('CV version sent.')->constrained()->nullOnDelete();
            $table->foreignId('letter_version_id')->nullable()->comment('Letter version chosen.')->constrained()->nullOnDelete();
            $table->longText('cover_letter')->nullable()->comment('Final cover letter, as sent.');
            $table->string('status', 16)->default('to_validate')->comment('Status (App\Enums\ApplicationStatus): to_validate, validated, sent, followed_up, interview, rejected, abandoned.');
            $table->timestamp('validated_at')->nullable()->comment('Date Emmanuel validated the application.');
            $table->timestamp('sent_at')->nullable()->comment('Date Emmanuel sent it himself.');
            $table->date('follow_up_at')->nullable()->comment('Follow-up date: sent date plus 10 days, editable.');
            $table->text('notes')->nullable()->comment('Free notes.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('applications');
    }
};
