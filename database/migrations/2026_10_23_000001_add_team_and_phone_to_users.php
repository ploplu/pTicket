<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Admins and operators: shown in the staff list and usable in signatures
        // as {{agent.team}} and {{agent.phone}}.
        Schema::table('users', function (Blueprint $table) {
            $table->string('team', 100)->nullable()->after('name');
            $table->string('phone', 40)->nullable()->after('team');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['team', 'phone']);
        });
    }
};
