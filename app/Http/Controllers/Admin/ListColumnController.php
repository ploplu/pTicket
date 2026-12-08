<?php

namespace App\Http\Controllers\Admin;

use App\Tickets\TicketColumns;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * The columns of the ticket list and their order, the same for every admin and
 * operator. Operators never see custom field columns of queues they cannot access.
 */
class ListColumnController extends AdminController
{
    public function edit(TicketColumns $columns): View
    {
        $available = $columns->available();
        $chosen = $columns->selected();

        // Shown columns first, in their order; then the others as offered.
        $order = [...$chosen, ...array_diff(array_keys($available), $chosen)];

        return view('admin.columns.edit', [
            'order' => $order,
            'labels' => $available,
            'chosen' => $chosen,
            'fieldQueues' => $columns->fields()->mapWithKeys(fn ($f) => ['field:'.$f->id => $f->queue?->name])->filter()->all(),
            'maxFields' => TicketColumns::MAX_FIELDS,
        ]);
    }

    /**
     * Saves the ticked columns in the order they were sent ("reset" goes back to the defaults).
     */
    public function update(Request $request, TicketColumns $columns): RedirectResponse
    {
        if ($request->boolean('reset')) {
            $columns->save(null);
            $this->audit('ticket_columns.reset');

            return $this->done('admin.columns.edit', __('admin.columns.saved'));
        }

        $available = $columns->available();
        $data = $request->validate([
            'columns' => ['array'],
            'columns.*' => ['string', Rule::in(array_keys($available))],
        ]);

        $chosen = TicketColumns::arrange($data['columns'] ?? [], $available);

        if (count(TicketColumns::fieldIds($chosen)) > TicketColumns::MAX_FIELDS) {
            return back()->withErrors(['columns' => __('admin.columns.max_fields', ['max' => TicketColumns::MAX_FIELDS])])->withInput();
        }

        $columns->save($chosen);
        $this->audit('ticket_columns.changed', null, ['columns' => $chosen]);

        return $this->done('admin.columns.edit', __('admin.columns.saved'));
    }
}
