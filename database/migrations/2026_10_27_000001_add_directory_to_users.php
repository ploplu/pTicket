<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            // local: password in this database; directory: Active Directory / LDAP decides at every sign-in.
            $table->string('auth_source', 16)->default('local')->after('password');
            $table->string('directory_username')->nullable()->index()->after('auth_source');
            $table->text('directory_dn')->nullable()->after('directory_username');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropIndex(['directory_username']);
            $table->dropColumn(['auth_source', 'directory_username', 'directory_dn']);
        });
    }
};
