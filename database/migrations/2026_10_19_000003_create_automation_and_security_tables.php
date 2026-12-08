<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('prefilter_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->unsignedInteger('position')->default(0)->index();
            $table->boolean('active')->default(true);
            // Null = applies to every mail account.
            $table->foreignId('mail_account_id')->nullable()->constrained()->cascadeOnDelete();
            $table->string('match_field', 16); // recipient | sender | subject | header
            $table->string('header_name')->nullable();
            $table->string('match_type', 16)->default('exact'); // exact | wildcard | contains
            $table->string('pattern');
            $table->string('action', 16); // queue | trash | classify
            $table->foreignId('target_queue_id')->nullable()->constrained('queues')->nullOnDelete();
            $table->string('classification', 16)->nullable();
            $table->boolean('stop_processing')->default(true);
            $table->timestamps();
        });

        Schema::create('event_rules', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('trigger', 32)->index(); // mail_received | ticket_created | status_changed | ...
            $table->json('conditions')->nullable();
            $table->boolean('active')->default(true);
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('event_actions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('event_rule_id')->constrained()->cascadeOnDelete();
            $table->string('type', 32); // send_mail | webhook | set_status | set_queue | ...
            $table->text('config')->nullable(); // encrypted JSON (may hold webhook secrets)
            $table->unsignedInteger('position')->default(0);
            $table->timestamps();
        });

        Schema::create('api_keys', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('key_prefix', 12)->unique(); // shown in the UI and used for lookup
            $table->string('key_hash');
            $table->json('scopes')->nullable();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('expires_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('magic_links', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });

        Schema::create('trusted_devices', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('token_hash', 64)->unique();
            $table->string('user_agent')->nullable();
            $table->string('ip_address', 45)->nullable();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('trusted_devices');
        Schema::dropIfExists('magic_links');
        Schema::dropIfExists('api_keys');
        Schema::dropIfExists('event_actions');
        Schema::dropIfExists('event_rules');
        Schema::dropIfExists('prefilter_rules');
    }
};
