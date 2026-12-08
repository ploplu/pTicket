<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// "Operators" are called "agents" now. Only the shown name changes; the key stays "operator".
// A name the admin already changed is kept.
return new class extends Migration
{
    public function up(): void
    {
        DB::table('roles')->where('key', 'operator')->where('name', 'Operator')->update(['name' => 'Agent', 'updated_at' => now()]);
    }

    public function down(): void
    {
        DB::table('roles')->where('key', 'operator')->where('name', 'Agent')->update(['name' => 'Operator', 'updated_at' => now()]);
    }
};
