<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_articles', function (Blueprint $table) {
            // Outbound mail only: queued | sent | failed
            $table->string('send_status', 8)->nullable()->after('headers');
            $table->text('send_error')->nullable()->after('send_status');
            $table->timestamp('sent_at')->nullable()->after('send_error');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_articles', function (Blueprint $table) {
            $table->dropColumn(['send_status', 'send_error', 'sent_at']);
        });
    }
};
