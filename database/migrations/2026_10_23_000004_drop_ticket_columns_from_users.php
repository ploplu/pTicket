<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The ticket list columns are now chosen by admins for everyone (setting "ticket_columns").
        if (Schema::hasColumn('users', 'ticket_columns')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('ticket_columns');
            });
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->json('ticket_columns')->nullable()->after('locale');
        });
    }
};
