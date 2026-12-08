<?php

namespace App\Console\Commands;

use App\Jobs\FetchMail;
use App\Mail\Inbound\MailboxFetcher;
use App\Models\MailAccount;
use App\Support\JobLog;
use Cron\CronExpression;
use Illuminate\Console\Command;
use Throwable;

class FetchMailCommand extends Command
{
    protected $signature = 'ticket:fetch-mail
        {account? : Mail account id; fetches it now regardless of its schedule}
        {--sync : Fetch in this process instead of queueing}';

    protected $description = 'Queue a fetch for every active mail account whose schedule is due (run every minute by the scheduler)';

    public function handle(MailboxFetcher $fetcher): int
    {
        if ($id = $this->argument('account')) {
            $account = MailAccount::findOrFail($id);

            if (! $this->option('sync')) {
                FetchMail::dispatch($account);
                $this->components->info("Fetch queued for {$account->name}.");

                return self::SUCCESS;
            }

            try {
                $stats = $fetcher->fetch($account);
            } catch (Throwable $e) {
                $this->components->error("{$account->name}: {$e->getMessage()}");

                return self::FAILURE;
            }

            $this->components->info("{$account->name}: ".($stats ? json_encode($stats) : 'no new mail'));

            return self::SUCCESS;
        }

        foreach (MailAccount::where('active', true)->get() as $account) {
            if ($this->isDue($account)) {
                $this->option('sync') ? $fetcher->fetch($account) : FetchMail::dispatch($account);
            }
        }

        return self::SUCCESS;
    }

    private function isDue(MailAccount $account): bool
    {
        $expression = $account->fetch_schedule ?: '*/5 * * * *';

        if (! CronExpression::isValidExpression($expression)) {
            $this->components->warn("Invalid schedule for {$account->name}: {$expression}");
            JobLog::channel()->warning('Mail account not fetched: its fetch schedule is invalid.', ['account' => $account->name, 'schedule' => $expression]);

            return false;
        }

        return (new CronExpression($expression))->isDue(now()->toDateTime(), config('app.timezone'));
    }
}
