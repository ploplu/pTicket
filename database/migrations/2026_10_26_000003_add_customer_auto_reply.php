<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            // Empty: no automatic answer to the customer.
            $table->foreignId('auto_reply_template_id')->nullable()->after('alert_template_id')->constrained('notification_templates')->nullOnDelete();
        });

        Schema::table('ticket_articles', function (Blueprint $table) {
            $table->boolean('auto_reply')->default(false)->after('type');
        });
    }

    public function down(): void
    {
        Schema::table('ticket_articles', function (Blueprint $table) {
            $table->dropColumn('auto_reply');
        });

        Schema::table('queues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('auto_reply_template_id');
        });
    }
};
