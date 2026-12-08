<?php

namespace App\Http\Controllers\Admin;

use App\Models\Ticket;
use App\Models\TicketType;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Ticket types. One is the default for new tickets; it cannot be deleted
 * or switched off. Deleting another type moves its tickets to the default.
 */
class TicketTypeController extends AdminController
{
    public function index(): View
    {
        return view('admin.types.index', ['types' => TicketType::withCount('tickets')->orderBy('position')->orderBy('name')->get()]);
    }

    public function create(): View
    {
        return view('admin.types.form', ['type' => new TicketType(['position' => (TicketType::max('position') ?? 0) + 10])]);
    }

    public function store(Request $request): RedirectResponse
    {
        $type = DB::transaction(fn () => $this->save(new TicketType, $request));
        $this->audit('ticket_type.created', $type, ['name' => $type->name]);

        return $this->done('admin.types.index', __('admin.saved'));
    }

    public function edit(TicketType $type): View
    {
        return view('admin.types.form', ['type' => $type]);
    }

    public function update(Request $request, TicketType $type): RedirectResponse
    {
        DB::transaction(fn () => $this->save($type, $request));
        $this->audit('ticket_type.updated', $type, ['name' => $type->name, 'default' => $type->is_default, 'active' => $type->active]);

        return $this->done('admin.types.index', __('admin.saved'));
    }

    public function destroy(TicketType $type): RedirectResponse
    {
        if ($type->is_default) {
            return back()->withErrors(['type' => __('admin.types.default_locked')]);
        }

        $moved = DB::transaction(function () use ($type) {
            $moved = Ticket::where('type_id', $type->id)->update(['type_id' => TicketType::defaultId()]);
            $type->delete();

            return $moved;
        });
        $this->audit('ticket_type.deleted', $type, ['name' => $type->name, 'tickets_moved' => $moved]);

        return $this->done('admin.types.index', __('admin.types.deleted', ['name' => $type->name, 'count' => $moved]));
    }

    private function save(TicketType $type, Request $request): TicketType
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60', Rule::unique('ticket_types', 'name')->ignore($type)],
            'slug' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9]+(?:[-_][a-z0-9]+)*$/', Rule::unique('ticket_types', 'slug')->ignore($type)],
            'icon' => ['nullable', 'string', 'max:8'],
            'position' => ['required', 'integer', 'min:0', 'max:9999'],
            'active' => ['boolean'],
            'is_default' => ['boolean'],
        ], ['name.unique' => __('admin.types.name_taken'), 'slug.unique' => __('admin.types.slug_taken')]);

        // The default type is always active, and there is always exactly one.
        $default = $request->boolean('is_default') || $type->is_default;
        $type->fill([
            'name' => trim($data['name']),
            'slug' => ($data['slug'] ?? null) ?: ($type->exists ? $type->slug : Str::slug($data['name'], '_')),
            'icon' => filled($data['icon'] ?? null) ? trim($data['icon']) : null,
            'position' => (int) $data['position'],
            'active' => $default || $request->boolean('active'),
            'is_default' => $default,
        ])->save();

        if ($default) {
            TicketType::whereKeyNot($type->id)->where('is_default', true)->update(['is_default' => false]);
        }

        return $type;
    }
}
