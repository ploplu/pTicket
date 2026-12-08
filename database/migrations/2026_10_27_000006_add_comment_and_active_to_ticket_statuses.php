<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_statuses', function (Blueprint $table) {
            $table->text('comment')->nullable()->after('color'); // what the status means, for staff
            $table->boolean('active')->default(true)->after('comment'); // inactive: cannot be chosen any more
        });
    }

    public function down(): void
    {
        Schema::table('ticket_statuses', function (Blueprint $table) {
            $table->dropColumn(['comment', 'active']);
        });
    }
};
