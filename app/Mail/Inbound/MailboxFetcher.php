<?php

namespace App\Mail\Inbound;

use App\Mail\OAuth\OAuthTokens;
use App\Models\MailAccount;
use App\Support\JobLog;
use Illuminate\Support\Facades\Cache;
use Throwable;
use Webklex\PHPIMAP\Client;
use Webklex\PHPIMAP\ClientManager;

/**
 * Fetches unread mail from an account's IMAP folder and hands each message to
 * the InboundProcessor. Processed messages are deleted, or flagged as seen
 * when the account keeps mail on the server. A message that cannot be
 * processed is flagged (\Seen + \Flagged) so it is not retried forever.
 */
class MailboxFetcher
{
    public function __construct(
        private readonly MessageParser $parser,
        private readonly InboundProcessor $processor,
        private readonly OAuthTokens $tokens,
    ) {}

    /**
     * @return array<string, int> count per result (created, appended, ...) plus "failed"
     */
    public function fetch(MailAccount $account, ?int $limit = null): array
    {
        // One fetch per account at a time, whether started by the scheduler or by hand.
        $lock = Cache::lock('mail-fetch:'.$account->id, 900);

        if (! $lock->get()) {
            throw new FetchInProgressException(__('admin.mail.fetch_busy', ['name' => $account->name]));
        }

        try {
            return $this->fetchUnlocked($account, $limit);
        } finally {
            $lock->release();
        }
    }

    /**
     * @return array<string, int>
     */
    private function fetchUnlocked(MailAccount $account, ?int $limit): array
    {
        $stats = [];
        $client = $this->connect($account);

        try {
            $folder = $client->getFolderByPath($account->imap_folder ?: 'INBOX');

            if (! $folder) {
                throw new \RuntimeException("Folder {$account->imap_folder} not found.");
            }

            $messages = $folder->query()
                ->whereUnseen()
                ->leaveUnread()
                ->setFetchOrder('asc')
                ->limit($limit ?? config('ticket.mail.fetch_limit'))
                ->get();

            $deleted = false;

            foreach ($messages as $message) {
                try {
                    $result = $this->processor->process($account, $this->parser->fromWebklex($message));
                    $stats[$result] = ($stats[$result] ?? 0) + 1;

                    if ($account->leave_on_server) {
                        $message->setFlag('Seen');
                    } else {
                        $message->delete(expunge: false);
                        $deleted = true;
                    }
                } catch (Throwable $e) {
                    $stats['failed'] = ($stats['failed'] ?? 0) + 1;
                    JobLog::channel()->error('Inbound message failed; it is flagged in the mailbox.', [
                        'account' => $account->name,
                        'uid' => $message->getUid(),
                        'error' => JobLog::error($e),
                    ]);
                    $message->setFlag(['Seen', 'Flagged']);
                }
            }

            if ($deleted) {
                $client->expunge();
            }

            $account->forceFill(['last_fetched_at' => now(), 'last_error' => null])->save();
        } catch (Throwable $e) {
            $account->forceFill(['last_error' => mb_substr($e->getMessage(), 0, 1000)])->save();
            JobLog::channel()->error('Mail fetch failed.', ['account' => $account->name, 'error' => JobLog::error($e)]);

            throw $e;
        } finally {
            $client->disconnect();
        }

        return $stats;
    }

    /**
     * Connects, logs in and examines the configured folder without fetching.
     *
     * @return int number of messages in the folder
     *
     * @throws \Throwable when the connection or login fails or the folder is missing
     */
    public function test(MailAccount $account): int
    {
        $client = $this->connect($account);

        try {
            $folder = $client->getFolderByPath($account->imap_folder ?: 'INBOX');

            if (! $folder) {
                throw new \RuntimeException("Connected, but folder {$account->imap_folder} does not exist.");
            }

            return (int) ($folder->examine()['exists'] ?? 0);
        } finally {
            $client->disconnect();
        }
    }

    /**
     * Opens and authenticates the IMAP connection (used by the connection test too).
     */
    public function connect(MailAccount $account): Client
    {
        $client = (new ClientManager)->make([
            'host' => $account->imap_host,
            'port' => $account->imap_port,
            'protocol' => 'imap',
            'encryption' => in_array($account->imap_encryption, MailAccount::ENCRYPTIONS, true) ? $account->imap_encryption : 'ssl',
            'validate_cert' => true,
            'username' => $account->imap_username ?: $account->email,
            'password' => $account->usesOAuth() ? $this->tokens->accessToken($account) : (string) $account->credential('password'),
            'authentication' => $account->usesOAuth() ? 'oauth' : null,
            'timeout' => config('ticket.mail.imap_timeout'),
        ]);

        $client->connect();

        return $client;
    }
}
