<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // The counter behind each ticket number, so numbers no longer have to be parsed.
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('number_period', 8)->nullable()->after('number');
            $table->unsignedInteger('number_seq')->nullable()->after('number_period');
            $table->index(['number_period', 'number_seq']);
        });

        // Earlier numbers of renumbered tickets, still recognised in mail subjects and searches.
        Schema::create('ticket_number_aliases', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('number')->index();
            $table->timestamp('created_at')->nullable();
            $table->unique(['ticket_id', 'number']);
        });

        // Existing numbers use the original "<prefix>YYYYMMDD-NNNN" scheme with a daily counter.
        DB::table('tickets')->select(['id', 'number'])->orderBy('id')->chunk(500, function ($tickets) {
            foreach ($tickets as $ticket) {
                if (preg_match('/(\d{8})-(\d+)$/', $ticket->number, $m)) {
                    DB::table('tickets')->where('id', $ticket->id)->update(['number_period' => $m[1], 'number_seq' => (int) $m[2]]);
                }
            }
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_number_aliases');

        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex(['number_period', 'number_seq']);
            $table->dropColumn(['number_period', 'number_seq']);
        });
    }
};
