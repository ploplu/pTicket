<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Business hours and holidays: SLAs with a calendar only count time inside its hours.
        Schema::create('calendars', function (Blueprint $table) {
            $table->id();
            $table->string('name', 80)->unique();
            $table->string('timezone', 64)->default('Europe/Luxembourg');
            $table->json('hours');      // ISO weekday (1 = Monday) => [["08:00","12:00"], ["13:00","17:00"]]
            $table->text('holidays')->nullable(); // one per line: "2026-12-24 Name", "12-25 Name" (yearly), "easter+1 Name"
            $table->timestamps();
        });

        Schema::table('slas', function (Blueprint $table) {
            $table->foreignId('calendar_id')->nullable()->after('solution_hours')->constrained()->nullOnDelete();
        });

        // Pauses as time ranges, so they can be measured in business hours too.
        Schema::table('tickets', function (Blueprint $table) {
            $table->json('sla_pauses')->nullable()->after('sla_paused_seconds');
        });

        $now = now();
        $weekday = [['08:00', '12:00'], ['13:00', '17:00']];
        DB::table('calendars')->insert([
            'name' => 'Luxembourg office hours',
            'timezone' => 'Europe/Luxembourg',
            'hours' => json_encode(['1' => $weekday, '2' => $weekday, '3' => $weekday, '4' => $weekday, '5' => $weekday, '6' => [], '7' => []]),
            'holidays' => implode("\n", [
                '01-01 New Year\'s Day', 'easter+1 Easter Monday', '05-01 Labour Day', '05-09 Europe Day',
                'easter+39 Ascension Day', 'easter+50 Whit Monday', '06-23 National Day', '08-15 Assumption Day',
                '11-01 All Saints\' Day', '12-25 Christmas Day', '12-26 St Stephen\'s Day',
            ]),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropColumn('sla_pauses');
        });
        Schema::table('slas', function (Blueprint $table) {
            $table->dropConstrainedForeignId('calendar_id');
        });
        Schema::dropIfExists('calendars');
    }
};
