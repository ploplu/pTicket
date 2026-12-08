<?php

namespace App\Console\Commands;

use App\Support\JobLog;
use App\Tickets\TimeEvents;
use Illuminate\Console\Command;

class TimeEventsCommand extends Command
{
    protected $signature = 'ticket:time-events';

    protected $description = 'Run the time-based event rules: SLA due soon / breached, no activity (run every minute by the scheduler)';

    public function handle(TimeEvents $events): int
    {
        $fired = $events->run();
        if (array_sum($fired) > 0) {
            JobLog::channel()->info('Time events fired.', $fired);
        }

        $this->components->info("Pending dates reached: {$fired['pending']}, SLA events: {$fired['sla']}, idle events: {$fired['idle']}.");

        return self::SUCCESS;
    }
}
