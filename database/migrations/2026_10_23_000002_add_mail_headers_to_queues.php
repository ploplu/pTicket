<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Custom headers added to the queue's outgoing mail: [{name, value}, ...].
        Schema::table('queues', function (Blueprint $table) {
            $table->json('mail_headers')->nullable()->after('send_mail_account_id');
        });
    }

    public function down(): void
    {
        Schema::table('queues', function (Blueprint $table) {
            $table->dropColumn('mail_headers');
        });
    }
};
