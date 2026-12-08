<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            // Customers are created on first contact and have no password until they register.
            $table->string('password')->nullable();
            $table->string('type', 16)->default('customer')->index(); // admin | operator | customer
            $table->string('classification', 16)->default('human')->index(); // human | non_human | newsletter | spam
            $table->string('avatar_mode', 16)->default('gravatar'); // gravatar | initials
            $table->foreignId('theme_id')->nullable()->constrained()->nullOnDelete();
            $table->string('locale', 8)->nullable();
            $table->boolean('is_active')->default(true);
            $table->boolean('mfa_enabled')->default(true);
            $table->string('mfa_method', 8)->nullable(); // totp | email
            $table->text('totp_secret')->nullable();
            $table->unsignedSmallInteger('mfa_remember_days')->default(7);
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
        });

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
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('users');
        Schema::dropIfExists('password_reset_tokens');
        Schema::dropIfExists('sessions');
    }
};
