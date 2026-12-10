<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Pending jobs live in Redis (queue connection "redis"); MySQL only keeps
 * job batches and failed jobs, so they survive a Redis restart.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('job_batches', function (Blueprint $table) {
            $table->comment('Queue job batches (Laravel Bus::batch), with their progress.');
            $table->string('id')->primary()->comment('Batch identifier (UUID).');
            $table->string('name')->comment('Batch name.');
            $table->integer('total_jobs')->comment('Number of jobs in the batch.');
            $table->integer('pending_jobs')->comment('Jobs not processed yet.');
            $table->integer('failed_jobs')->comment('Jobs that failed.');
            $table->longText('failed_job_ids')->comment('Identifiers of the failed jobs (JSON).');
            $table->mediumText('options')->nullable()->comment('Serialized batch options and callbacks.');
            $table->integer('cancelled_at')->nullable()->comment('Unix timestamp of the cancellation, if cancelled.');
            $table->integer('created_at')->comment('Unix timestamp of the creation.');
            $table->integer('finished_at')->nullable()->comment('Unix timestamp of the end of the batch.');
        });

        Schema::create('failed_jobs', function (Blueprint $table) {
            $table->comment('Queue jobs that failed after their last attempt, kept for inspection and retry.');
            $table->id()->comment('Primary key.');
            $table->string('uuid')->unique()->comment('Job identifier, used by "queue:retry".');
            $table->text('connection')->comment('Queue connection name.');
            $table->text('queue')->comment('Queue name.');
            $table->longText('payload')->comment('Serialized job, as pushed on the queue.');
            $table->longText('exception')->comment('Exception message and stack trace.');
            $table->timestamp('failed_at')->useCurrent()->comment('Failure date.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('failed_jobs');
        Schema::dropIfExists('job_batches');
    }
};
