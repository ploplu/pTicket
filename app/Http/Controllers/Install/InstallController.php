<?php

namespace App\Http\Controllers\Install;

use App\Http\Controllers\Controller;
use App\Support\Installer;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;
use Throwable;

class InstallController extends Controller
{
    public function __construct(private readonly Installer $installer) {}

    public function welcome(): View
    {
        return view('install.welcome', [
            'requirements' => $this->installer->requirements(),
            'ready' => $this->installer->requirementsMet(),
        ]);
    }

    public function database(Request $request): View|RedirectResponse
    {
        if (! $this->installer->requirementsMet()) {
            return redirect()->route('install.welcome');
        }

        $db = $this->sessionDatabase($request) ?? [];
        unset($db['password']);

        return view('install.database', ['db' => $db + [
            'driver' => 'sqlite',
            'path' => database_path('database.sqlite'),
            'host' => '127.0.0.1',
            'port' => 3306,
            'database' => '',
            'username' => '',
        ]]);
    }

    public function storeDatabase(Request $request): RedirectResponse
    {
        $db = $request->validate([
            'driver' => ['required', 'in:sqlite,mysql'],
            'path' => ['nullable', 'required_if:driver,sqlite', 'string', 'max:500'],
            'host' => ['nullable', 'required_if:driver,mysql', 'string', 'max:255'],
            'port' => ['nullable', 'required_if:driver,mysql', 'integer', 'between:1,65535'],
            'database' => ['nullable', 'required_if:driver,mysql', 'string', 'max:64', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'username' => ['nullable', 'required_if:driver,mysql', 'string', 'max:255'],
            'password' => ['nullable', 'string', 'max:255'],
        ]);

        if ($error = $this->installer->testDatabase($db)) {
            return back()->withInput($request->except('password'))
                ->withErrors(['driver' => __('install.db_failed', ['error' => $error])]);
        }

        // Kept encrypted: the session store is a plain file until installation completes.
        $request->session()->put('install.db', Crypt::encrypt($db));

        return redirect()->route('install.site');
    }

    public function site(Request $request): View|RedirectResponse
    {
        if (! $this->sessionDatabase($request)) {
            return redirect()->route('install.database');
        }

        return view('install.site', [
            'appUrl' => $request->getSchemeAndHttpHost().$request->getBasePath(),
            'secure' => $request->secure(),
        ]);
    }

    public function storeSite(Request $request): RedirectResponse
    {
        $db = $this->sessionDatabase($request);

        if (! $db) {
            return redirect()->route('install.database');
        }

        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'app_url' => ['required', 'url:http,https', 'max:255'],
            'timezone' => ['nullable', 'timezone:all'],
            'logo' => ['nullable', 'file', 'mimes:'.implode(',', config('ticket.logo_mimes')), 'max:'.config('ticket.logo_max_kb')],
            'force_https' => ['boolean'],
            'production' => ['boolean'],
            'admin_name' => ['required', 'string', 'max:100'],
            'admin_email' => ['required', 'email:rfc', 'max:255'],
            'admin_password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        try {
            $this->installer->install([
                'db' => $db,
                'app_name' => $data['app_name'],
                'app_url' => $data['app_url'],
                'timezone' => $data['timezone'] ?? 'UTC',
                'force_https' => $request->boolean('force_https'),
                'production' => $request->boolean('production'),
                'admin_name' => $data['admin_name'],
                'admin_email' => $data['admin_email'],
                'admin_password' => $data['admin_password'],
                'logo' => $request->file('logo'),
            ]);
        } catch (Throwable $e) {
            Log::error('Installation failed', ['exception' => $e]);

            return back()->withInput($request->except('admin_password', 'admin_password_confirmation'))
                ->withErrors(['install' => __('install.failed', ['error' => $e->getMessage()])]);
        }

        $request->session()->forget('install.db');

        return redirect()->route('home')->with('status', __('install.done'));
    }

    /**
     * @return array<string, mixed>|null
     */
    private function sessionDatabase(Request $request): ?array
    {
        $encrypted = $request->session()->get('install.db');

        try {
            return $encrypted ? Crypt::decrypt($encrypted) : null;
        } catch (Throwable) {
            return null;
        }
    }
}
