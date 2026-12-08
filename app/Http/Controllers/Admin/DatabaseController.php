<?php

namespace App\Http\Controllers\Admin;

use App\Backup\DatabaseTransfer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Crypt;
use Illuminate\View\View;
use Throwable;

/**
 * Administration → Database: schema updates and the wizard that moves all
 * data to another database (1. target → 2. check and confirm → 3. move).
 */
class DatabaseController extends AdminController
{
    private const SESSION_KEY = 'admin.database.target';

    public function __construct(private readonly DatabaseTransfer $transfer) {}

    public function index(Request $request): View
    {
        return view('admin.database.index', [
            'current' => $this->transfer->current(),
            'target' => $this->target($request) ?? [],
        ]);
    }

    public function migrate(): RedirectResponse
    {
        $output = $this->transfer->runPendingMigrations();
        $this->audit('database.migrated');

        return $this->done('admin.database.index', __('admin.database.migrated'))->with('migrate_output', $output);
    }

    /**
     * Step 1 → 2: test the target and remember it (encrypted, password included) for the next step.
     */
    public function check(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'driver' => ['required', 'in:sqlite,mysql'],
            'path' => ['nullable', 'string', 'max:500', 'not_in::memory:'],
            'host' => ['nullable', 'required_if:driver,mysql', 'string', 'max:255'],
            'port' => ['nullable', 'required_if:driver,mysql', 'integer', 'between:1,65535'],
            'database' => ['nullable', 'required_if:driver,mysql', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'username' => ['nullable', 'required_if:driver,mysql', 'string', 'max:255'],
            'db_password' => ['nullable', 'string', 'max:255'],
        ]);

        $target = ['driver' => $data['driver']] + ($data['driver'] === 'sqlite'
            ? ['path' => $data['path'] ?? null]
            : ['host' => $data['host'], 'port' => (int) $data['port'], 'database' => $data['database'], 'username' => $data['username'], 'password' => $data['db_password'] ?? '']);

        try {
            $this->transfer->inspect($target);
        } catch (Throwable $e) {
            return back()->withInput($request->except('db_password'))->withErrors(['target' => $e->getMessage()]);
        }

        $request->session()->put(self::SESSION_KEY, Crypt::encrypt($target));

        return redirect()->route('admin.database.review');
    }

    public function review(Request $request): View|RedirectResponse
    {
        if (! $target = $this->target($request)) {
            return redirect()->route('admin.database.index');
        }

        try {
            $info = $this->transfer->inspect($target);
        } catch (Throwable $e) {
            return redirect()->route('admin.database.index')->withErrors(['target' => $e->getMessage()]);
        }

        return view('admin.database.review', [
            'current' => $this->transfer->current(),
            'info' => $info,
        ]);
    }

    public function move(Request $request): RedirectResponse
    {
        if (! $target = $this->target($request)) {
            return redirect()->route('admin.database.index');
        }

        $request->validate([
            'confirm' => ['required', 'in:MOVE'],
            'replace' => ['boolean'],
        ], ['confirm.in' => __('admin.database.type_move')]);
        $this->confirmPassword($request, 'move');

        $description = $this->transfer->describe($target);
        $this->audit('database.move_started', $description);

        try {
            $result = $this->transfer->move($target, $request->boolean('replace'));
        } catch (Throwable $e) {
            return back()->withErrors(['move' => $e->getMessage()]);
        }

        $this->audit('database.moved', $description, ['rows' => array_sum($result['tables'])]);

        // The new database has no sessions: sign out cleanly instead of failing on the next request.
        $request->session()->forget(self::SESSION_KEY);
        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('admin.database.moved', [
            'target' => $description,
            'rows' => number_format(array_sum($result['tables'])),
        ]));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function target(Request $request): ?array
    {
        try {
            return ($stored = $request->session()->get(self::SESSION_KEY)) ? Crypt::decrypt($stored) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
