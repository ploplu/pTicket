<?php

namespace App\Console\Commands;

use App\Support\Settings;
use Illuminate\Console\Command;

class MaintenanceCommand extends Command
{
    protected $signature = 'ticket:maintenance {state? : on or off (omit to show the current state)}';

    protected $description = 'Block (or allow again) sign-in for everyone except admins';

    public function handle(Settings $settings): int
    {
        $state = $this->argument('state');

        if ($state === null) {
            $this->line('Maintenance mode is '.($settings->get('maintenance_mode', false) ? 'ON' : 'OFF').'.');

            return self::SUCCESS;
        }

        if (! in_array($state, ['on', 'off'], true)) {
            $this->components->error('State must be "on" or "off".');

            return self::FAILURE;
        }

        $settings->set('maintenance_mode', $state === 'on');
        $this->components->info('Maintenance mode '.strtoupper($state).'. '.($state === 'on' ? 'Only admins can sign in.' : ''));

        return self::SUCCESS;
    }
}
