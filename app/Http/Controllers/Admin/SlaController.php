<?php

namespace App\Http\Controllers\Admin;

use App\Models\Calendar;
use App\Models\Sla;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * SLAs: hours for first response, next update and solution. Deleting one
 * leaves its queues and tickets without an SLA.
 */
class SlaController extends AdminController
{
    public function index(): View
    {
        return view('admin.slas.index', [
            'slas' => Sla::withCount(['queues', 'tickets'])->with(['queues:id,name,sla_id', 'calendar:id,name'])->orderBy('name')->get(),
        ]);
    }

    public function create(): View
    {
        return view('admin.slas.form', ['sla' => new Sla, 'calendars' => Calendar::orderBy('name')->pluck('name', 'id')]);
    }

    public function store(Request $request): RedirectResponse
    {
        $sla = Sla::create($this->validated($request, null));
        $this->audit('sla.created', $sla, $sla->only(['name', 'first_response_hours', 'update_hours', 'solution_hours']));

        return $this->done('admin.slas.index', __('admin.saved'));
    }

    public function edit(Sla $sla): View
    {
        return view('admin.slas.form', ['sla' => $sla, 'calendars' => Calendar::orderBy('name')->pluck('name', 'id')]);
    }

    public function update(Request $request, Sla $sla): RedirectResponse
    {
        $sla->update($this->validated($request, $sla));
        $this->audit('sla.updated', $sla, $sla->only(['name', 'first_response_hours', 'update_hours', 'solution_hours', 'active']));

        return $this->done('admin.slas.index', __('admin.saved'));
    }

    public function destroy(Sla $sla): RedirectResponse
    {
        $sla->delete();
        $this->audit('sla.deleted', $sla, ['name' => $sla->name]);

        return $this->done('admin.slas.index', __('admin.deleted'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Sla $sla): array
    {
        $hours = ['nullable', 'integer', 'min:1', 'max:8760'];
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80', Rule::unique('slas', 'name')->ignore($sla)],
            'first_response_hours' => $hours,
            'update_hours' => $hours,
            'solution_hours' => $hours,
            'calendar_id' => ['nullable', 'integer', 'exists:calendars,id'],
            'comment' => ['nullable', 'string', 'max:2000'],
            'active' => ['boolean'],
        ], ['name.unique' => __('admin.slas.name_taken')]);

        return [
            'name' => trim($data['name']),
            'first_response_hours' => $data['first_response_hours'] ?? null,
            'update_hours' => $data['update_hours'] ?? null,
            'solution_hours' => $data['solution_hours'] ?? null,
            'calendar_id' => isset($data['calendar_id']) ? (int) $data['calendar_id'] : null,
            'comment' => filled($data['comment'] ?? null) ? trim($data['comment']) : null,
            'active' => $request->boolean('active'),
        ];
    }
}
