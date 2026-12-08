<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Links shown to visitors and customers in the portal (your website, privacy policy, imprint, …).
        Schema::create('portal_links', function (Blueprint $table) {
            $table->id();
            $table->string('label', 80);
            $table->string('url', 500);
            $table->string('placement', 8)->default('footer'); // header | footer
            $table->unsignedInteger('position')->default(0);
            $table->boolean('new_tab')->default(false);
            $table->boolean('active')->default(true);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('portal_links');
    }
};
