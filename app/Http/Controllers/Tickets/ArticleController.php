<?php

namespace App\Http\Controllers\Tickets;

use App\Http\Controllers\Controller;
use App\Jobs\SendArticleMail;
use App\Models\Signature;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\User;
use App\Portal\PortalAccess;
use App\Rules\EmailList;
use App\Support\MailHtml;
use App\Tickets\AgentNotifier;
use App\Tickets\TicketService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

class ArticleController extends Controller
{
    public function __construct(private readonly TicketService $tickets) {}

    public function reply(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'to' => ['required', 'string', 'max:5000', new EmailList],
            'cc' => ['nullable', 'string', 'max:5000', new EmailList],
            'bcc' => ['nullable', 'string', 'max:5000', new EmailList],
            'subject' => ['nullable', 'string', 'max:250'],
            'format' => ['required', Rule::in(['html', 'text'])],
            'body' => ['required', 'string', 'max:200000'],
            'quote' => ['boolean'],
            'signature_id' => $this->signatureRule(),
            'status_id' => ['nullable', 'integer', 'exists:ticket_statuses,id'],
            ...$this->attachmentRules(),
        ]);

        $this->tickets->reply($ticket, $data + ['attachments' => $request->file('attachments', [])], $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.reply_sent'));
    }

    public function note(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'format' => ['required', Rule::in(['html', 'text'])],
            'body' => ['required', 'string', 'max:200000'],
            'mention_ids' => ['array', 'max:50'],
            'mention_ids.*' => ['integer'],
            ...$this->attachmentRules(),
        ]);

        // Colleagues to notify: named at the top of the note, so everyone sees who was asked.
        $mentioned = User::whereKey($data['mention_ids'] ?? [])->get()
            ->filter(fn (User $u) => $u->isStaff() && $u->is_active && $u->can('view', $ticket) && ! $u->is($request->user()))->values();
        if ($mentioned->isNotEmpty()) {
            $names = $mentioned->map(fn (User $u) => '@'.$u->name)->join(' ');
            $data['body'] = $data['format'] === 'html' ? '<p>'.e($names).'</p>'.$data['body'] : $names."\n".$data['body'];
        }

        $article = $this->tickets->note($ticket, $data + ['attachments' => $request->file('attachments', [])], $request->user());
        app(AgentNotifier::class)->noteAdded($ticket, $article, $request->user(), $mentioned->pluck('id')->all());

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.note_added'));
    }

    public function forward(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('update', $ticket);

        $data = $request->validate([
            'to' => ['required', 'string', 'max:5000', new EmailList],
            'cc' => ['nullable', 'string', 'max:5000', new EmailList],
            'format' => ['required', Rule::in(['html', 'text'])],
            'body' => ['nullable', 'string', 'max:200000'],
            'article_id' => ['nullable', 'integer'],
            'signature_id' => $this->signatureRule(),
            ...$this->attachmentRules(),
        ]);

        $this->tickets->forward($ticket, $data + ['attachments' => $request->file('attachments', [])], $request->user());

        return redirect()->route('tickets.show', $ticket)->with('status', __('tickets.forwarded'));
    }

    public function resend(Ticket $ticket, TicketArticle $article): RedirectResponse
    {
        $this->authorize('update', $ticket);
        abort_unless($article->ticket_id === $ticket->id && $article->type === 'outbound' && $article->send_status === 'failed', 404);
        $this->tickets->ensureCanSendMail($ticket);

        $article->forceFill(['send_status' => 'queued', 'send_error' => null])->save();
        SendArticleMail::dispatch($article);

        return back()->with('status', __('tickets.resent'));
    }

    /**
     * The sanitised HTML body, served for a sandboxed iframe with its own
     * restrictive CSP: no scripts, no remote resources, inline styles allowed.
     */
    public function body(Request $request, Ticket $ticket, TicketArticle $article, PortalAccess $access): Response
    {
        abort_unless($request->user()?->can('view', $ticket) || $access->canView($request, $ticket), 403);
        abort_unless($article->ticket_id === $ticket->id && $article->body_html, 404);
        abort_if($article->isInternal() && ! $request->user()?->isStaff(), 404);

        $byCid = $article->attachments->whereNotNull('content_id')->keyBy('content_id');

        $html = preg_replace_callback(
            '#'.preg_quote(MailHtml::CID_PREFIX, '#').'([^"\'\s)]+)#',
            fn ($m) => ($attachment = $byCid->get(rawurldecode($m[1]))) ? route('attachments.show', $attachment) : '',
            $article->body_html,
        );

        // Images from other websites only when the reader clicked "Show images" (?images=1).
        $images = $request->boolean('images') ? "'self' data: https: http:" : "'self' data:";

        return response()->view('tickets.article-body', ['html' => $html], 200, [
            'Content-Security-Policy' => "default-src 'none'; img-src {$images}; style-src 'unsafe-inline'; base-uri 'none'; form-action 'none'; frame-ancestors 'self'",
            'X-Frame-Options' => 'SAMEORIGIN',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Signature picked in the form: an id, 0 for none; missing means the queue's default.
     *
     * @return list<mixed>
     */
    private function signatureRule(): array
    {
        return ['nullable', 'integer', function (string $attribute, mixed $value, \Closure $fail) {
            if ((int) $value !== 0 && ! Signature::whereKey((int) $value)->exists()) {
                $fail(__('validation.exists', ['attribute' => __('tickets.signature')]));
            }
        }];
    }

    /**
     * @return array<string, list<mixed>>
     */
    private function attachmentRules(): array
    {
        return [
            'attachments' => ['array', 'max:20'],
            'attachments.*' => ['file', 'max:'.(config('ticket.mail.max_attachment_mb') * 1024)],
        ];
    }
}
