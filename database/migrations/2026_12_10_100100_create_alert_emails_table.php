<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Job alert e-mails, kept in full and never deleted (specification: full retention).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('alert_emails', function (Blueprint $table) {
            $table->comment('Job alert e-mails read in the Gmail label "Offres", kept in full.');
            $table->id()->comment('Primary key.');
            $table->string('message_id')->unique()->comment('Gmail message identifier; makes the ingestion idempotent.');
            $table->text('sender')->comment('Sender, as written in the From header.');
            $table->text('subject')->nullable()->comment('Subject of the e-mail.');
            $table->timestamp('received_at')->nullable()->comment('Date the e-mail was received.');
            $table->json('headers')->nullable()->comment('Every header of the e-mail (JSON).');
            $table->longText('body_html')->nullable()->comment('HTML body, untouched.');
            $table->longText('body_text')->nullable()->comment('Plain text body, untouched.');
            $table->timestamp('parsed_at')->nullable()->comment('Date the offers were extracted from the e-mail; empty until then.');
            $table->unsignedInteger('offers_found')->nullable()->comment('Number of offers extracted; 0 for an e-mail without offers (newsletter).');
            $table->timestamp('created_at')->nullable()->comment('Date the e-mail was stored.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('alert_emails');
    }
};
