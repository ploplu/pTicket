<?php

namespace Database\Seeders;

use App\Enums\TicketState;
use App\Models\TicketStatus;
use Illuminate\Database\Seeder;

class TicketStatusSeeder extends Seeder
{
    public function run(): void
    {
        $statuses = [
            ['name' => 'New', 'slug' => 'new', 'state' => TicketState::New, 'color' => '#2563eb'],
            ['name' => 'Open', 'slug' => 'open', 'state' => TicketState::Open, 'color' => '#16a34a'],
            ['name' => 'Paused', 'slug' => 'paused', 'state' => TicketState::Paused, 'color' => '#d97706'],
            ['name' => 'Closed', 'slug' => 'closed', 'state' => TicketState::Closed, 'color' => '#6b7280'],
            ['name' => 'Deleted', 'slug' => 'deleted', 'state' => TicketState::Deleted, 'color' => '#dc2626'],
        ];

        foreach ($statuses as $position => $status) {
            $model = TicketStatus::updateOrCreate(
                ['slug' => $status['slug']],
                $status + ['position' => $position, 'is_system' => true],
            );

            // New installs: "Paused" reminds at its pending date (later changes by admins are kept).
            if ($model->wasRecentlyCreated && $status['slug'] === 'paused') {
                $model->update(['pending_action' => 'remind']);
            }
        }

        // A paused status that closes by itself at its pending date; admins may change or delete it.
        TicketStatus::firstOrCreate(['slug' => 'pending_close'], [
            'name' => 'Pending close',
            'state' => TicketState::Paused,
            'color' => '#a16207',
            'comment' => 'Waiting for the customer; closes by itself at the pending date unless they answer.',
            'pending_action' => 'close',
            'position' => 2,
            'is_system' => false,
        ]);
    }
}
