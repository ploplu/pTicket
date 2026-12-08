<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('event_rules', function (Blueprint $table) {
            // "No activity for N hours" rules: N.
            $table->unsignedInteger('hours')->nullable()->after('trigger');
        });

        // Time-based events that already fired, so each fires once per SLA cycle or idle period.
        Schema::create('ticket_rule_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->string('key', 150);
            $table->timestamp('fired_at');
            $table->unique(['ticket_id', 'key']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_rule_events');
        Schema::table('event_rules', function (Blueprint $table) {
            $table->dropColumn('hours');
        });
    }
};
