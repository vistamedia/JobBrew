<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Column and table comments feed DOCS/src/03-schema-base-de-donnees.md (decision 0016).
 * There is no password reset table: the single account is managed with "make user" (decision 0014).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->comment('Filament accounts. JobBrew has a single account, created or reset with "make user".');
            $table->id()->comment('Primary key.');
            $table->string('name')->comment('Display name shown in Filament.');
            $table->string('email')->unique()->comment('Login e-mail address.');
            $table->timestamp('email_verified_at')->nullable()->comment('Unused: the account is created from the command line.');
            $table->string('password')->comment('Password hash (bcrypt).');
            $table->rememberToken()->comment('"Remember me" token.');
            $table->timestamp('created_at')->nullable()->comment('Creation date.');
            $table->timestamp('updated_at')->nullable()->comment('Last update date.');
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->comment('Web sessions of the Filament back office.');
            $table->string('id')->primary()->comment('Session identifier stored in the cookie.');
            $table->foreignId('user_id')->nullable()->index()->comment('Signed-in account, if any.');
            $table->string('ip_address', 45)->nullable()->comment('Client IP address.');
            $table->text('user_agent')->nullable()->comment('Client browser user agent.');
            $table->longText('payload')->comment('Serialized session data.');
            $table->integer('last_activity')->index()->comment('Unix timestamp of the last request.');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
