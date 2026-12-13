<?php

namespace App\Http\Controllers\Portal;

use App\Enums\TicketState;
use App\Http\Controllers\Controller;
use App\Mail\Inbound\InboundProcessor;
use App\Models\Ticket;
use App\Models\TicketArticle;
use App\Models\TicketStatus;
use App\Notifications\SetPasswordNotification;
use App\Portal\MagicLinks;
use App\Portal\PortalAccess;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\View\View;

/**
 * The customer side: ticket list (signed-in customers), a single ticket
 * (signed in or via magic link), answering, and creating a login.
 */
class PortalController extends Controller
{
    public function __construct(
        private readonly PortalAccess $access,
        private readonly Settings $settings,
    ) {}

    public function magic(Request $request, string $token, MagicLinks $links): RedirectResponse|Response
    {
        if ($this->settings->get('maintenance_mode', false)) {
            return response()->view('portal.unavailable', ['reason' => __('account.maintenance')], 503);
        }

        $link = $links->resolve($token);

        if (! $link) {
            return response()->view('portal.unavailable', ['reason' => __('portal.link_invalid')], 410);
        }

        $request->session()->regenerate();
        $this->access->grant($request, $link);

        // Redirect so the token does not stay in the address bar, history or Referer headers.
        return redirect()->route('portal.show', $link->ticket);
    }

    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();

        if ($user->isStaff()) {
            return redirect()->route('tickets.index');
        }

        abort_unless($user->hasPermission('portal:read'), 403);

        // Their own tickets, and their colleagues' when the organization shares tickets.
        $shared = $user->organization_id && $user->organization?->shared;

        return view('portal.index', [
            'shared' => $shared,
            'tickets' => Ticket::query()
                ->when($shared,
                    fn ($q) => $q->whereHas('customer', fn ($c) => $c->where('organization_id', $user->organization_id)),
                    fn ($q) => $q->where('customer_id', $user->id))
                ->whereHas('status', fn ($q) => $q->where('state', '!=', TicketState::Deleted))
                ->with(['status', 'customer'])
                ->latest('last_activity_at')
                ->paginate(20),
        ]);
    }

    public function show(Request $request, Ticket $ticket): View|RedirectResponse|Response
    {
        if ($request->user()?->isStaff()) {
            return redirect()->route('tickets.show', $ticket);
        }

        if ($blocked = $this->guard($request, $ticket)) {
            return $blocked;
        }

        // Merged: the conversation continues in the target, if it is the same customer's ticket.
        if ($ticket->merged_into_id && ($target = $ticket->mergeTarget()) && $target->customer_id === $ticket->customer_id) {
            $this->access->grantTicket($request, $target->id, (int) $target->customer_id);

            return redirect()->route('portal.show', $target);
        }

        $ticket->load(['status', 'articles' => fn ($q) => $q->whereNotIn('type', TicketArticle::INTERNAL_TYPES)->with('attachments')]);

        return view('portal.show', [
            'ticket' => $ticket,
            'customer' => $ticket->customer,
            'signedIn' => $request->user() !== null,
        ]);
    }

    public function reply(Request $request, Ticket $ticket): RedirectResponse|Response
    {
        if ($blocked = $this->guard($request, $ticket)) {
            return $blocked;
        }

        $customer = $this->access->customer($request, $ticket);
        abort_unless($customer?->hasPermission('portal:reply'), 403);

        $data = $request->validate([
            'body' => ['required', 'string', 'max:50000'],
            'attachments' => ['array', 'max:10'],
            'attachments.*' => ['file', 'max:'.(config('ticket.mail.max_attachment_mb') * 1024)],
        ]);

        $article = DB::transaction(function () use ($ticket, $customer, $data, $request) {
            $article = $ticket->articles()->create([
                'type' => 'inbound',
                'author_id' => $customer->id,
                'from' => '"'.str_replace('"', '', $customer->name).'" <'.$customer->email.'>',
                'subject' => $ticket->subject,
                'body_text' => trim(str_replace("\r\n", "\n", $data['body'])),
                'headers' => ['x-ticket-source' => ['portal']],
            ]);

            foreach ($request->file('attachments', []) as $upload) {
                $article->attachments()->create([
                    'filename' => InboundProcessor::safeFilename($upload->getClientOriginalName()),
                    'mime' => $upload->getMimeType() ?: 'application/octet-stream',
                    'size' => $upload->getSize(),
                    'path' => $upload->storeAs("attachments/{$ticket->id}/{$article->id}", (string) Str::uuid(), 'local'),
                ]);
            }

            // A customer answer reopens a closed or paused ticket.
            if (in_array($ticket->state(), [TicketState::Closed, TicketState::Paused], true)) {
                $ticket->transitionTo(TicketStatus::forState(TicketState::Open));
            }

            $ticket->forceFill(['last_activity_at' => now()])->save();

            return $article;
        });

        app(\App\Tickets\AgentNotifier::class)->customerReplied($ticket, $article);

        return redirect()->route('portal.show', $ticket)->with('status', __('portal.reply_sent'));
    }

    /**
     * Emails the customer a link to choose a password. Sent to their own
     * address, so holding a forwarded magic link is not enough.
     */
    public function requestLogin(Request $request, Ticket $ticket): RedirectResponse|Response
    {
        if ($blocked = $this->guard($request, $ticket)) {
            return $blocked;
        }

        $customer = $ticket->customer;
        abort_unless($customer && ! $customer->isStaff() && app(\App\Support\LocalLogin::class)->customersAllowed(), 403);

        $key = 'portal-login:'.$customer->id;

        if (! RateLimiter::tooManyAttempts($key, 3)) {
            RateLimiter::hit($key, 3600);
            $customer->notify(new SetPasswordNotification(Password::broker()->createToken($customer)));
        }

        return back()->with('status', __('portal.login_mail_sent', ['email' => $customer->email]));
    }

    private function guard(Request $request, Ticket $ticket): Response|RedirectResponse|null
    {
        if ($this->settings->get('maintenance_mode', false) && ! $request->user()?->isAdmin()) {
            return response()->view('portal.unavailable', ['reason' => __('account.maintenance')], 503);
        }

        if (! $this->access->canView($request, $ticket)) {
            return $request->user() ? abort(404) : redirect()->guest(route('login'));
        }

        return null;
    }
}
