<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Canned replies: inserted into answers and notes by agents, with placeholders.
        Schema::create('text_modules', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80);
            $table->string('keyword', 40)->unique(); // typed as ::keyword in the editor
            $table->text('body');
            $table->foreignId('queue_id')->nullable()->constrained()->nullOnDelete(); // null: every queue
            $table->boolean('active')->default(true);
            $table->timestamps();
        });

        // One-click sets of ticket changes (status, owner, queue, priority, type, tags, note).
        Schema::create('macros', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('icon', 8)->nullable();
            $table->json('changes');
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('macros');
        Schema::dropIfExists('text_modules');
    }
};
