<?php

namespace App\Http\Controllers;

use App\Tickets\DashboardStats;
use App\Tickets\WebForm;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Http\Request;
use Illuminate\View\View;

class HomeController extends Controller
{
    /**
     * Guests see the landing page (request form + sign in), staff the
     * dashboard, customers their portal.
     */
    public function __invoke(Request $request, WebForm $webForm): View|RedirectResponse
    {
        if (! $request->user()) {
            if (! $webForm->portalEnabled()) {
                return redirect()->route('login');
            }

            return view('landing', [
                'formEnabled' => $webForm->enabled(),
                'topics' => $webForm->topics(),
                'confirm' => $webForm->confirmationRequired(),
                'started' => Crypt::encryptString((string) time()),
            ]);
        }

        if (! $request->user()->isStaff()) {
            return redirect()->route('portal.index');
        }

        $stats = new DashboardStats($request->user());
        $daily = $stats->daily();

        return view('home', [
            'byStatus' => $stats->byStatus(),
            'perQueue' => $stats->perQueue(),
            'myActiveCount' => $stats->myActiveCount(),
            'myActive' => $stats->myActive(),
            'unassigned' => $stats->unassignedCount(),
            'newToday' => $stats->newToday(),
            'newThisWeek' => $stats->newThisWeek(),
            'firstResponse' => $stats->firstResponse(),
            'daily' => $daily,
            'dailyMax' => max(1, ...array_map(fn ($d) => max($d['created'], $d['closed']), $daily)),
            'mail' => ['week' => $stats->mail('week'), 'month' => $stats->mail('month')],
        ]);
    }
}
