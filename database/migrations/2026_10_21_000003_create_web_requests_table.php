<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Requests from the public form waiting for the sender to confirm their
     * address. They become tickets on confirmation and expire otherwise.
     */
    public function up(): void
    {
        Schema::create('web_requests', function (Blueprint $table) {
            $table->id();
            $table->string('token_hash', 64)->unique(); // sha256 of the link token; the token itself is never stored
            $table->string('name', 100);
            $table->string('email');
            $table->string('subject', 250);
            $table->text('body');
            $table->string('ip', 45)->nullable();
            $table->timestamp('expires_at')->index();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('web_requests');
    }
};
