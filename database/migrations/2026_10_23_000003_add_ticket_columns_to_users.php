<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Columns a staff member shows in the ticket list; null = the defaults.
        Schema::table('users', function (Blueprint $table) {
            $table->json('ticket_columns')->nullable()->after('locale');
        });
    }

    public function down(): void
    {
        // Already gone once 2026_10_23_000004 has run.
        if (Schema::hasColumn('users', 'ticket_columns')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('ticket_columns');
            });
        }
    }
};
