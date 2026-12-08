<?php

namespace App\Jobs;

use App\Mail\Inbound\FetchInProgressException;
use App\Mail\Inbound\MailboxFetcher;
use App\Models\MailAccount;
use App\Support\JobLog;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Fetches one mail account. Unique per account so slow servers never get
 * two overlapping fetches.
 */
class FetchMail implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 300;

    public int $uniqueFor = 600;

    public function __construct(public readonly MailAccount $account) {}

    public function uniqueId(): string
    {
        return (string) $this->account->id;
    }

    public function handle(MailboxFetcher $fetcher): void
    {
        if (! $this->account->active) {
            JobLog::channel()->info('Mail fetch skipped: the account is switched off.', ['account' => $this->account->name]);

            return;
        }

        try {
            $stats = $fetcher->fetch($this->account);
        } catch (FetchInProgressException) {
            // An admin is fetching this account by hand right now.
            JobLog::channel()->info('Mail fetch skipped: another fetch of this account is running.', ['account' => $this->account->name]);

            return;
        }

        // Fetches without new mail are routine: only worth a debug line.
        JobLog::channel()->log($stats ? 'info' : 'debug', $stats ? 'Mail fetched.' : 'Mail fetched: no new mail.',
            ['account' => $this->account->name] + $stats);
    }
}
