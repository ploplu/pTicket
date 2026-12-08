<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // In-app notifications for agents (Laravel's database channel).
        if (! Schema::hasTable('notifications')) {
            Schema::create('notifications', function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->string('type');
                $table->morphs('notifiable');
                $table->text('data');
                $table->timestamp('read_at')->nullable();
                $table->timestamps();
            });
        }

        // Agents following a ticket get its customer replies and colleagues' notes.
        Schema::create('ticket_followers', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['ticket_id', 'user_id']);
            $table->index('user_id');
        });

        // Per agent: which notifications also come by mail (kind => bool).
        Schema::table('users', function (Blueprint $table) {
            $table->json('notification_prefs')->nullable()->after('mfa_remember_days');
        });
    }

    public function down(): void
    {
        // Tables pointing at users go first: SQLite rebuilds "users" to drop a column.
        Schema::dropIfExists('ticket_followers');
        Schema::dropIfExists('notifications');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('notification_prefs');
        });
    }
};
