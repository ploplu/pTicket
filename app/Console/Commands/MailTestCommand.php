<?php

namespace App\Console\Commands;

use App\Mail\Inbound\MailboxFetcher;
use App\Models\MailAccount;
use Illuminate\Console\Command;
use Throwable;

class MailTestCommand extends Command
{
    protected $signature = 'ticket:mail-test {account : Mail account id}';

    protected $description = 'Test the IMAP connection and login of a mail account without fetching anything';

    public function handle(MailboxFetcher $fetcher): int
    {
        $account = MailAccount::findOrFail($this->argument('account'));

        try {
            $count = $fetcher->test($account);
        } catch (Throwable $e) {
            $this->components->error("{$account->name}: {$e->getMessage()}");

            return self::FAILURE;
        }

        $this->components->info("Connected to {$account->imap_host} as ".($account->imap_username ?: $account->email).'.');
        $this->components->twoColumnDetail('Folder', $account->imap_folder);
        $this->components->twoColumnDetail('Messages', (string) $count);

        return self::SUCCESS;
    }
}
