<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('ticket_types', function (Blueprint $table) {
            $table->id();
            $table->string('name', 60)->unique();
            $table->string('slug', 60)->unique(); // stable name for event rules and the API
            $table->string('icon', 8)->nullable();
            $table->unsignedInteger('position')->default(0);
            $table->boolean('active')->default(true);
            $table->boolean('is_default')->default(false);
            $table->timestamps();
        });

        $now = now();
        foreach ([['Incident', '🔥'], ['Problem', '🧩'], ['Request', '🙋'], ['Task', '✅'], ['Unclassified', '❔']] as $i => [$name, $icon]) {
            DB::table('ticket_types')->insert([
                'name' => $name, 'slug' => strtolower($name), 'icon' => $icon, 'position' => ($i + 1) * 10,
                'active' => true, 'is_default' => $name === 'Unclassified', 'created_at' => $now, 'updated_at' => $now,
            ]);
        }

        Schema::table('tickets', function (Blueprint $table) {
            $table->foreignId('type_id')->nullable()->after('status_id')->constrained('ticket_types')->nullOnDelete();
        });

        DB::table('tickets')->update(['type_id' => DB::table('ticket_types')->where('is_default', true)->value('id')]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropConstrainedForeignId('type_id');
        });
        Schema::dropIfExists('ticket_types');
    }
};
