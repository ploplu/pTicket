<?php

namespace App\Jobs;

use App\Mail\Outbound\NoMailAccountException;
use App\Mail\Outbound\OutboundMailer;
use App\Models\TicketArticle;
use App\Support\FailedJobs;
use App\Support\JobLog;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Throwable;

/**
 * Sends an outbound article (reply or forward) and records the outcome on it.
 */
class SendArticleMail implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public function __construct(public readonly TicketArticle $article) {}

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(OutboundMailer $mailer): void
    {
        if ($this->article->send_status === 'sent') {
            return;
        }

        try {
            $mailer->send($this->article);
        } catch (NoMailAccountException $e) {
            // Retrying cannot help until an admin sets an account: fail right away.
            $this->fail($e);

            return;
        }

        $this->article->forceFill(['send_status' => 'sent', 'send_error' => null, 'sent_at' => now()])->save();

        JobLog::channel()->info('Mail sent.', $this->details());

        // Earlier failed attempts of this answer no longer need attention.
        try {
            app(FailedJobs::class)->forgetArticle($this->article->id);
        } catch (Throwable) {
            // The failed jobs table is optional for sending.
        }
    }

    public function failed(?Throwable $exception): void
    {
        JobLog::channel()->error('Mail not sent.', $this->details() + ['error' => JobLog::error((string) $exception?->getMessage())]);

        $this->article->forceFill([
            'send_status' => 'failed',
            'send_error' => mb_substr((string) $exception?->getMessage(), 0, 1000),
        ])->save();
    }

    /**
     * @return array<string, mixed>
     */
    private function details(): array
    {
        return array_filter([
            'ticket' => $this->article->ticket?->number,
            'article' => $this->article->id,
            'type' => $this->article->type,
            'to' => $this->article->to,
            'cc' => $this->article->cc,
        ]);
    }
}
