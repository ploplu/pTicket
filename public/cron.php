<?php

/*
| The scheduler for hosts whose cron job cannot run `php artisan schedule:run`.
| Call it every minute (every 5 minutes also works), in one of two ways:
|
|   As a PHP file:   /usr/local/bin/php /home/youruser/ticket/public/cron.php
|   As a web address: https://helpdesk.example.com/cron.php?key=<TICKET_CRON_KEY from .env>
|
| The web address only works once TICKET_CRON_KEY is set in .env.
| The due tasks run inside this PHP process, so proc_open is not needed.
|
| If this file was copied into a separate web root (public_html), point $project
| at the helpdesk folder, as in index.php.
*/

use App\Console\Commands\CronCommand;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\BufferedOutput;

$project = __DIR__.'/..';

$web = PHP_SAPI !== 'cli';

$reply = function (int $status, string $text) use ($web): never {
    if ($web) {
        http_response_code($status);
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Robots-Tag: noindex');
    }
    echo $text, "\n";
    exit($status === 200 ? 0 : 1);
};

if ($web) {
    // Finish the run even if the caller gives up waiting.
    ignore_user_abort(true);
}
@set_time_limit(0);

require $project.'/vendor/autoload.php';
$app = require $project.'/bootstrap/app.php';

$kernel = $app->make(Kernel::class);
$kernel->bootstrap();

if ($web) {
    $key = (string) config('ticket.cron_key');
    $given = $_GET['key'] ?? '';
    if (strlen($key) < 32) {
        $reply(403, 'Not enabled: set TICKET_CRON_KEY (at least 32 characters) in .env.');
    }
    if (! is_string($given) || ! hash_equals($key, $given)) {
        $reply(403, 'Wrong key.');
    }
}

if (! is_file(config('ticket.install_lock'))) {
    $reply(200, 'Not installed yet: nothing to do.');
}

// Time left before PHP stops this script, so the queue worker can end in time.
$limit = (int) ini_get('max_execution_time');
$left = $limit > 0 ? max(1, $limit - (int) (microtime(true) - ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true)))) : 0;

$output = new BufferedOutput;
$status = $kernel->call('ticket:cron', ['--max-seconds' => $left], $output);
$kernel->terminate(new ArrayInput([]), $status);

$reply($status === CronCommand::SUCCESS ? 200 : 500, trim($output->fetch()));
