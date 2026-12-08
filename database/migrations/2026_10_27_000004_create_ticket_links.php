<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "Related tickets": every link is stored in both directions.
        Schema::create('ticket_links', function (Blueprint $table) {
            $table->foreignId('ticket_id')->constrained()->cascadeOnDelete();
            $table->foreignId('related_ticket_id')->constrained('tickets')->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('created_at')->nullable();
            $table->primary(['ticket_id', 'related_ticket_id']);
            $table->index('related_ticket_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_links');
    }
};
