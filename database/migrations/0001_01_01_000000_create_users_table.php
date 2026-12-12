<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Accounts of everyone who uses the shop — customers, sellers and staff — plus
 * the session, token and verification tables that belong to them.
 *
 * This file is the consolidation of the original users migration and every
 * later "add columns to users" migration, so a fresh install creates the table
 * in its final shape in one step (the project is deployed with
 * `php artisan migrate:fresh --seed`).
 *
 *   address book    city, state, address, zip — pre-fills the checkout
 *   access          is_admin, is_active, last_login_at, provider(+_id)
 *   e-mail codes    verification_code(+_expires_at, _attempts), stored hashed
 *   reset codes     password_reset_code(+_expires_at, _attempts), stored hashed
 *
 * The code columns are listed in `User::$hidden`, which is what keeps them out
 * of the GraphQL schema LaraQL builds from the table.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->string('avatar')->nullable();
            $table->string('phone')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');

            // Staff flag and the suspension switch an administrator uses when
            // someone leaves: a suspended account keeps its history but cannot
            // sign in.
            $table->boolean('is_admin')->default(false);
            $table->boolean('is_active')->default(true);
            $table->timestamp('last_login_at')->nullable();

            // Social sign-in: the provider ("google") and the id there.
            $table->string('provider')->nullable();
            $table->string('provider_id')->nullable();

            // The customer's address book, pre-filling the checkout form.
            $table->string('city')->nullable();
            $table->string('state')->nullable();
            $table->string('address')->nullable();
            $table->string('zip')->nullable();

            // One time e-mail verification code: a hash, its expiry and the
            // number of wrong attempts, so a leaked row cannot be replayed.
            $table->string('verification_code')->nullable();
            $table->timestamp('verification_code_expires_at')->nullable();
            $table->unsignedTinyInteger('verification_attempts')->default(0);

            // The same scheme for password resets: the customer types the six
            // digits they received together with the new password.
            $table->string('password_reset_code')->nullable();
            $table->timestamp('password_reset_code_expires_at')->nullable();
            $table->unsignedTinyInteger('password_reset_attempts')->default(0);

            $table->rememberToken();
            $table->timestamps();
        });

        // The framework's signed-link reset table. The shop resets through the
        // hashed code on the user itself; the table stays because the broker
        // and its config still refer to it.
        Schema::create('password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        // Rows for the e-mail verification flow, keyed by address.
        Schema::create('email_verification_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('email_verification_tokens');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('users');
    }
};
