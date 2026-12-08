<?php

namespace App\Http\Controllers;

use App\Models\Ticket;
use App\Notifications\AgentNotice;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * An agent's notifications (🔔), following tickets, and which notifications
 * also come by mail.
 */
class NotificationController extends Controller
{
    public function index(Request $request): View
    {
        return view('notifications.index', [
            'notifications' => $request->user()->notifications()->latest()->paginate(30),
        ]);
    }

    /**
     * Opens the ticket of a notification and marks it read.
     */
    public function open(Request $request, string $id): RedirectResponse
    {
        $notification = $request->user()->notifications()->findOrFail($id);
        $notification->markAsRead();
        $ticket = Ticket::find($notification->data['ticket_id'] ?? null);

        return $ticket && $request->user()->can('view', $ticket)
            ? redirect()->route('tickets.show', $ticket)
            : redirect()->route('notifications.index')->withErrors(['notification' => __('notifications.gone')]);
    }

    public function readAll(Request $request): RedirectResponse
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('status', __('notifications.all_read'));
    }

    public function follow(Request $request, Ticket $ticket): RedirectResponse
    {
        $this->authorize('view', $ticket);
        $following = $ticket->followers()->toggle([$request->user()->id => ['created_at' => now()]]);

        return back()->with('status', $following['attached'] ? __('notifications.following') : __('notifications.unfollowed'));
    }

    public function preferences(Request $request): View
    {
        return view('account.notifications', ['user' => $request->user(), 'kinds' => AgentNotice::KINDS]);
    }

    public function updatePreferences(Request $request): RedirectResponse
    {
        $request->validate(['mail' => ['array'], 'mail.*' => ['in:1']]);
        $chosen = array_keys((array) $request->input('mail', []));

        $request->user()->forceFill([
            'notification_prefs' => collect(AgentNotice::KINDS)->mapWithKeys(fn ($kind) => [$kind => in_array($kind, $chosen, true)])->all(),
        ])->save();

        return back()->with('status', __('notifications.saved'));
    }
}
