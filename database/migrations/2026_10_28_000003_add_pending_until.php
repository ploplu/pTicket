<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ticket_statuses', function (Blueprint $table) {
            // Paused statuses only: what happens at the ticket's "pending until" date (remind | close).
            $table->string('pending_action', 8)->nullable()->after('active');
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->timestamp('pending_until')->nullable()->index()->after('paused_at');
        });

        // The built-in paused status reminds; a new one closes by itself.
        DB::table('ticket_statuses')->where('slug', 'paused')->where('is_system', true)->update(['pending_action' => 'remind']);
        // Existing installs only: fresh ones get it from TicketStatusSeeder (no statuses exist yet here).
        if (DB::table('ticket_statuses')->where('slug', 'paused')->exists() && DB::table('ticket_statuses')->where('slug', 'pending_close')->doesntExist()) {
            DB::table('ticket_statuses')->insert([
                'name' => DB::table('ticket_statuses')->where('name', 'Pending close')->exists() ? 'Pending close (auto)' : 'Pending close',
                'slug' => 'pending_close',
                'state' => 'paused',
                'color' => '#a16207',
                'comment' => 'Waiting for the customer; closes by itself at the pending date unless they answer.',
                'active' => true,
                'pending_action' => 'close',
                'position' => (int) DB::table('ticket_statuses')->where('slug', 'paused')->value('position'),
                'is_system' => false,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        // Tickets paused right now (reminder status) get a date, so they do not wait forever.
        DB::table('tickets')->whereIn('status_id', DB::table('ticket_statuses')->where('pending_action', 'remind')->pluck('id'))
            ->whereNull('pending_until')->update(['pending_until' => now()->addDay()]);
    }

    public function down(): void
    {
        // Tickets in "Pending close" go back to the built-in paused status before it is removed.
        $pendingClose = DB::table('ticket_statuses')->where('slug', 'pending_close')->value('id');
        if ($pendingClose) {
            DB::table('tickets')->where('status_id', $pendingClose)->update(['status_id' => DB::table('ticket_statuses')->where('slug', 'paused')->value('id')]);
            DB::table('ticket_statuses')->where('id', $pendingClose)->delete();
        }
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['pending_until']);
            $table->dropColumn('pending_until');
        });
        Schema::table('ticket_statuses', function (Blueprint $table) {
            $table->dropColumn('pending_action');
        });
    }
};
