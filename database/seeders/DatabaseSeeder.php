<?php

namespace Database\Seeders;

use App\Models\Group;
use App\Models\Queue;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Base data every installation needs. Safe to run repeatedly.
     */
    public function run(): void
    {
        $this->call([
            TicketStatusSeeder::class,
            ThemeSeeder::class,
        ]);

        $group = Group::firstOrCreate(['name' => 'Support'], ['icon' => 'users']);
        $queue = Queue::firstOrCreate(['name' => 'General'], ['icon' => '📥', 'alert_on_new' => true]);
        $queue->groups()->syncWithoutDetaching([$group->id => ['receives_alerts' => true]]);
    }
}
