<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('slas', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            // Whole hours; null = not measured.
            $table->unsignedInteger('first_response_hours')->nullable();
            $table->unsignedInteger('update_hours')->nullable();
            $table->unsignedInteger('solution_hours')->nullable();
            $table->text('comment')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        Schema::table('queues', function (Blueprint $table) {
            $table->foreignId('sla_id')->nullable()->after('auto_reply_template_id')->constrained('slas')->nullOnDelete();
        });

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('sla_id')->nullable()->after('priority')->constrained('slas')->nullOnDelete();
            $table->boolean('sla_manual')->default(false)->after('sla_id'); // chosen by hand: does not follow the queue
            $table->timestamp('last_update_at')->nullable()->after('first_response_at'); // last answer from staff
            $table->timestamp('paused_at')->nullable()->after('last_update_at');
            $table->timestamp('resumed_at')->nullable()->after('paused_at'); // end of the last pause: the update clock starts again
            $table->unsignedInteger('sla_paused_seconds')->default(0)->after('resumed_at'); // time spent paused: SLA clocks stop
        });

        // Last staff answer of existing tickets.
        $last = DB::table('ticket_articles')->where('type', 'outbound')->where('auto_reply', false)
            ->whereNotNull('author_id')->groupBy('ticket_id')->select('ticket_id', DB::raw('max(created_at) as at'))->get();
        foreach ($last as $row) {
            DB::table('tickets')->where('id', $row->ticket_id)->update(['last_update_at' => $row->at]);
        }

        // Tickets paused right now: their pause starts now.
        $paused = DB::table('ticket_statuses')->where('state', 'paused')->pluck('id');
        DB::table('tickets')->whereIn('status_id', $paused)->update(['paused_at' => now()]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sla_id');
            $table->dropColumn(['sla_manual', 'last_update_at', 'paused_at', 'resumed_at', 'sla_paused_seconds']);
        });
        Schema::table('queues', function (Blueprint $table) {
            $table->dropConstrainedForeignId('sla_id');
        });
        Schema::dropIfExists('slas');
    }
};
