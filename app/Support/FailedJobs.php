<?php

namespace App\Support;

use App\Jobs\SendArticleMail;
use App\Models\MailAccount;
use App\Models\TicketArticle;
use Illuminate\Queue\Failed\FailedJobProviderInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * The failed jobs table (queue:failed), for the administration.
 *
 * A failed answer that was sent later (by a retry or "Send again") is
 * "resolved": it no longer needs attention and is removed.
 */
class FailedJobs
{
    public function __construct(private readonly FailedJobProviderInterface $failer) {}

    /**
     * Failed jobs that still need attention, newest first.
     *
     * @return Collection<int, array{id: string, failed_at: ?Carbon, job: string, error: string, details: array<string, string>, ticket: ?\App\Models\Ticket}>
     */
    public function open(): Collection
    {
        return $this->all()->reject(fn (array $job) => $job['resolved'])->values();
    }

    public function openCount(): int
    {
        return $this->open()->count();
    }

    /**
     * Removes the failures of answers that were sent after all.
     */
    public function pruneResolved(): int
    {
        return $this->all()->filter(fn (array $job) => $job['resolved'])
            ->each(fn (array $job) => $this->failer->forget($job['id']))->count();
    }

    /** Called once an answer is sent: its earlier failures are settled. */
    public function forgetArticle(int $articleId): void
    {
        $this->all()->filter(fn (array $job) => $job['article_id'] === $articleId)
            ->each(fn (array $job) => $this->failer->forget($job['id']));
    }

    public function forget(string $id): bool
    {
        return $this->failer->forget($id);
    }

    public function flush(): void
    {
        $this->failer->flush();
    }

    /**
     * @return Collection<int, array<string, mixed>>
     */
    private function all(): Collection
    {
        $rows = collect($this->failer->all())->map(fn ($row) => $this->parse((object) $row));

        // Load the articles (with their tickets) and accounts the jobs refer to in one go.
        $articles = TicketArticle::with('ticket')->whereIn('id', $rows->pluck('article_id')->filter()->unique())->get()->keyBy('id');
        $accounts = MailAccount::whereIn('id', $rows->pluck('account_id')->filter()->unique())->pluck('name', 'id');

        return $rows->map(function (array $job) use ($articles, $accounts) {
            $article = $job['article_id'] ? $articles->get($job['article_id']) : null;
            $job['ticket'] = $article?->ticket;
            $job['resolved'] = $job['job'] === class_basename(SendArticleMail::class)
                && ($article === null || $article->send_status === 'sent');

            if ($job['account_id']) {
                $job['details']['account'] = $accounts[$job['account_id']] ?? '#'.$job['account_id'];
            }
            if ($article) {
                $job['details']['to'] = (string) $article->to;
            }

            return $job;
        })->sortByDesc(fn (array $job) => $job['failed_at']?->getTimestamp())->values();
    }

    /**
     * Reads what a job was about from its serialized payload, without
     * unserializing it (which would load models or fail on deleted ones).
     *
     * @return array<string, mixed>
     */
    private function parse(object $row): array
    {
        $payload = json_decode((string) ($row->payload ?? ''), true) ?: [];
        $command = (string) ($payload['data']['command'] ?? '');
        $model = fn (string $class) => preg_match('/"'.preg_quote($class, '/').'";s:2:"id";i:(\d+);/', $command, $m) ? (int) $m[1] : null;
        $string = fn (string $name) => preg_match('/s:'.strlen($name).':"'.$name.'";s:\d+:"([^"]*)";/', $command, $m) ? $m[1] : null;

        $details = array_filter([
            'event' => $string('event'),
            'url' => ($url = $string('url')) ? JobLog::host($url) : null,
        ]);

        return [
            'id' => (string) ($row->uuid ?? $row->id),
            'failed_at' => isset($row->failed_at) ? Carbon::parse($row->failed_at, config('app.timezone')) : null,
            'job' => class_basename((string) ($payload['displayName'] ?? 'unknown')),
            // The first line of the stored exception, without the exception class and the
            // " in /path/to/File.php:123" PHP adds at its end (server paths are not for the page).
            'error' => JobLog::error(preg_replace(['/^[\w\\\\]+: /', '#\s+in\s+(?:[A-Za-z]:)?[\\\\/].*:\d+$#'], '', strtok((string) ($row->exception ?? ''), "\n") ?: '')),
            'details' => $details,
            'article_id' => $model(TicketArticle::class),
            'account_id' => $model(MailAccount::class),
        ];
    }
}
