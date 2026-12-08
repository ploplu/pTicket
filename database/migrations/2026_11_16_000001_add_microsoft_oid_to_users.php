<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The Microsoft Entra ID object id a staff account signed in with the first
 * time. Later Microsoft sign-ins must come from that same Microsoft account.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('microsoft_oid', 64)->nullable()->unique()->after('directory_dn');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['microsoft_oid']);
            $table->dropColumn('microsoft_oid');
        });
    }
};
