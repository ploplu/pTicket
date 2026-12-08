<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('prefilter_rules', function (Blueprint $table) {
            // Tag names added to the ticket of every matching mail, whatever the rule's action.
            $table->json('tags')->nullable()->after('classification');
        });
    }

    public function down(): void
    {
        Schema::table('prefilter_rules', function (Blueprint $table) {
            $table->dropColumn('tags');
        });
    }
};
