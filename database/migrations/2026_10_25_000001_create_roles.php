<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Roles bundle permissions such as "ticket:write"; built-in ones have a key.
        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('key', 30)->nullable()->unique();
            $table->string('name', 100);
            $table->string('kind', 16)->default('staff'); // staff | customer
            $table->json('permissions');
            $table->timestamps();
        });

        $now = now();
        $roles = [
            // The admin role always has every staff permission (see Role::grants()).
            ['key' => 'admin', 'name' => 'Admin', 'kind' => 'staff', 'permissions' => []],
            ['key' => 'operator', 'name' => 'Operator', 'kind' => 'staff', 'permissions' => ['ticket:read', 'ticket:create', 'ticket:write', 'ticket:delete', 'ticket:export']],
            ['key' => 'customer', 'name' => 'Customer', 'kind' => 'customer', 'permissions' => ['portal:read', 'portal:reply']],
        ];

        foreach ($roles as $role) {
            DB::table('roles')->insert(['permissions' => json_encode($role['permissions'])] + $role + ['created_at' => $now, 'updated_at' => $now]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->foreignId('role_id')->nullable()->after('type')->constrained()->restrictOnDelete();
        });

        // Everybody gets the built-in role of their account type.
        foreach (DB::table('roles')->pluck('id', 'key') as $key => $id) {
            DB::table('users')->where('type', $key)->update(['role_id' => $id]);
        }
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('role_id');
        });

        Schema::dropIfExists('roles');
    }
};
