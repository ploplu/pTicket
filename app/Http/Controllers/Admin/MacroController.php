<?php

namespace App\Http\Controllers\Admin;

use App\Models\Macro;
use App\Models\Queue;
use App\Models\Tag;
use App\Models\TicketStatus;
use App\Models\TicketType;
use App\Models\User;
use App\Support\Placeholders;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Macros: one-click sets of ticket changes for agents.
 */
class MacroController extends AdminController
{
    public function index(): View
    {
        return view('admin.macros.index', ['macros' => Macro::orderBy('position')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return $this->form(new Macro(['changes' => [], 'position' => (Macro::max('position') ?? 0) + 10]));
    }

    public function store(Request $request): RedirectResponse
    {
        $macro = Macro::create($this->validated($request, null));
        $this->audit('macro.created', $macro, ['name' => $macro->name, 'changes' => $macro->changes]);

        return $this->done('admin.macros.index', __('admin.saved'));
    }

    public function edit(Macro $macro): View
    {
        return $this->form($macro);
    }

    public function update(Request $request, Macro $macro): RedirectResponse
    {
        $macro->update($this->validated($request, $macro));
        $this->audit('macro.updated', $macro, ['name' => $macro->name, 'changes' => $macro->changes]);

        return $this->done('admin.macros.index', __('admin.saved'));
    }

    public function destroy(Macro $macro): RedirectResponse
    {
        $macro->delete();
        $this->audit('macro.deleted', $macro, ['name' => $macro->name]);

        return $this->done('admin.macros.index', __('admin.deleted'));
    }

    private function form(Macro $macro): View
    {
        return view('admin.macros.form', [
            'macro' => $macro,
            'statuses' => TicketStatus::selectable()->orderBy('position')->pluck('name', 'id'),
            'queues' => Queue::tree(),
            'types' => TicketType::choices(),
            'staff' => User::whereIn('type', ['admin', 'operator'])->where('is_active', true)->orderBy('name')->pluck('name', 'id'),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Macro $macro): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('macros', 'name')->ignore($macro)],
            'icon' => ['nullable', 'string', 'max:8'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'active' => ['boolean'],
            'status_id' => ['nullable', 'integer', 'exists:ticket_statuses,id'],
            'owner' => ['nullable', 'string', 'regex:/^(me|none|\d+)$/'],
            'queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'priority' => ['nullable', 'integer', 'between:1,5'],
            'type_id' => ['nullable', 'integer', 'exists:ticket_types,id'],
            'add_tags' => ['nullable', 'string', 'max:2000'],
            'note' => ['nullable', 'string', 'max:20000'],
        ], ['name.unique' => __('admin.macros.name_taken')]);

        $changes = array_filter([
            'status_id' => isset($data['status_id']) ? (int) $data['status_id'] : null,
            'owner' => $data['owner'] ?? null,
            'queue_id' => isset($data['queue_id']) ? (int) $data['queue_id'] : null,
            'priority' => isset($data['priority']) ? (int) $data['priority'] : null,
            'type_id' => isset($data['type_id']) ? (int) $data['type_id'] : null,
            'add_tags' => Tag::parse($data['add_tags'] ?? null),
            'note' => filled($data['note'] ?? null) ? str_replace("\r\n", "\n", trim($data['note'])) : null,
        ], fn ($v) => $v !== null && $v !== '' && $v !== []);

        if (ctype_digit((string) ($changes['owner'] ?? '')) && ! User::whereKey((int) $changes['owner'])->whereIn('type', ['admin', 'operator'])->exists()) {
            throw ValidationException::withMessages(['owner' => __('tickets.owner_not_allowed')]);
        }
        if ($changes === []) {
            throw ValidationException::withMessages(['status_id' => __('admin.macros.empty')]);
        }
        if (isset($changes['note']) && ($unknown = Placeholders::unknown($changes['note']))) {
            throw ValidationException::withMessages(['note' => __('admin.templates.unknown_placeholders', ['list' => collect($unknown)->map(fn ($p) => '{{'.$p.'}}')->join(', ')])]);
        }

        return [
            'name' => trim($data['name']),
            'icon' => filled($data['icon'] ?? null) ? trim($data['icon']) : null,
            'position' => (int) $data['position'],
            'active' => $request->boolean('active'),
            'changes' => $changes,
        ];
    }
}
