<?php

namespace App\Http\Controllers\Admin;

use App\Enums\TicketState;
use App\Models\Ticket;
use App\Models\TicketStatus;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Statuses are labels on top of the five fixed lifecycle states. The seeded
 * (system) statuses keep their state and slug so every state always has one.
 */
class StatusController extends AdminController
{
    public function index(): View
    {
        return view('admin.statuses.index', [
            'statuses' => TicketStatus::query()->withCount('tickets')->orderBy('position')->orderBy('id')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.statuses.form', ['status' => new TicketStatus(['color' => '#6b7280', 'state' => TicketState::Open, 'position' => TicketStatus::max('position') + 1])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $data['slug'] = $this->uniqueSlug($data['name']);

        $status = TicketStatus::create($data);
        $this->audit('status.created', $status, ['name' => $status->name]);

        return $this->done('admin.statuses.index', __('admin.saved'));
    }

    public function edit(TicketStatus $status): View
    {
        return view('admin.statuses.form', ['status' => $status]);
    }

    public function update(Request $request, TicketStatus $status): RedirectResponse
    {
        $data = $this->validated($request, $status);

        if ($status->is_system) {
            unset($data['state']);
        }

        $status->update($data);
        $this->audit('status.updated', $status, ['name' => $status->name]);

        return $this->done('admin.statuses.index', __('admin.saved'));
    }

    /**
     * Tickets with the removed status move to the first other status of the same state.
     */
    public function destroy(TicketStatus $status): RedirectResponse
    {
        if ($status->is_system) {
            return back()->withErrors(['status' => __('admin.statuses.system_locked')]);
        }

        $replacement = TicketStatus::where('state', $status->state)->whereKeyNot($status->id)->orderBy('position')->orderBy('id')->firstOrFail();

        DB::transaction(function () use ($status, $replacement) {
            Ticket::where('status_id', $status->id)->update(['status_id' => $replacement->id]);
            $status->delete();
        });

        $this->audit('status.deleted', $status, ['name' => $status->name, 'moved_to' => $replacement->slug]);

        return $this->done('admin.statuses.index', __('admin.statuses.deleted', ['name' => $status->name, 'other' => $replacement->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?TicketStatus $status): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40', Rule::unique('ticket_statuses', 'name')->ignore($status)],
            'state' => [Rule::requiredIf(! $status?->is_system), Rule::enum(TicketState::class)],
            'color' => ['required', 'regex:/^#[0-9a-fA-F]{6}$/'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'comment' => ['nullable', 'string', 'max:1000'],
            'active' => ['boolean'],
            'pending_action' => ['nullable', Rule::in(TicketStatus::PENDING_ACTIONS)],
        ]);

        // A pending date only exists for paused statuses.
        $state = $status?->is_system ? $status->state : TicketState::tryFrom((string) ($data['state'] ?? ''));
        $data['pending_action'] = $state === TicketState::Paused ? ($data['pending_action'] ?? null) : null;

        return [
            ...$data,
            'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
            // Built-in statuses stay active: the helpdesk itself needs them (new tickets, closing, deleting).
            'active' => $status?->is_system || $request->boolean('active'),
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name, '_') ?: 'status';
        $slug = $base;

        for ($i = 2; TicketStatus::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}_{$i}";
        }

        return $slug;
    }
}
