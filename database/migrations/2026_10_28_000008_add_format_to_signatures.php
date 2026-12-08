<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // "text" (plain, as before) or "html" (sanitised formatted signature).
        Schema::table('signatures', function (Blueprint $table) {
            $table->string('format', 10)->default('text')->after('body');
        });
    }

    public function down(): void
    {
        Schema::table('signatures', function (Blueprint $table) {
            $table->dropColumn('format');
        });
    }
};
