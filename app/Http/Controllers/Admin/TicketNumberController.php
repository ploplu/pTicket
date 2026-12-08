<?php

namespace App\Http\Controllers\Admin;

use App\Models\Ticket;
use App\Support\LocalTime;
use App\Support\TicketNumbers;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * The format of ticket numbers. Changing it renumbers every ticket.
 */
class TicketNumberController extends AdminController
{
    public function edit(TicketNumbers $numbers): View
    {
        return view('admin.numbers.edit', [
            'format' => $numbers->format(),
            'digits' => $numbers->digits(),
            'today' => LocalTime::now(),
            'ticketCount' => Ticket::count(),
        ]);
    }

    public function update(Request $request, TicketNumbers $numbers): RedirectResponse
    {
        $data = $request->validate([
            'format' => ['required', 'string', 'max:100'],
            'digits' => ['required', 'integer', 'between:1,10'],
        ]);
        $format = trim($data['format']);
        $digits = (int) $data['digits'];

        if ($problem = TicketNumbers::problem($format, $digits)) {
            throw ValidationException::withMessages(['format' => __($problem, ['max' => TicketNumbers::MAX_LENGTH])]);
        }

        if ($format === $numbers->format() && $digits === $numbers->digits()) {
            return $this->done('admin.numbers.edit', __('admin.numbers.unchanged'));
        }

        $before = $numbers->format();
        $count = $numbers->change($format, $digits);
        $this->audit('ticket_numbers.changed', 'ticket_numbers', ['from' => $before, 'to' => $format, 'digits' => $digits, 'tickets' => $count]);

        return $this->done('admin.numbers.edit', trans_choice('admin.numbers.renumbered', $count, ['count' => $count]));
    }
}
