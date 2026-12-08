<?php

namespace App\Http\Controllers\Admin;

use App\Backup\BackupManager;
use App\Backup\EnvVault;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Throwable;

/**
 * Backups in the admin panel. Downloading and restoring hand over or replace
 * all data, so both ask for the admin's password again.
 */
class BackupController extends AdminController
{
    public function __construct(private readonly BackupManager $backups, private readonly Settings $settings) {}

    public function index(): View
    {
        return view('admin.backups.index', [
            'backups' => $this->backups->list(),
            'dir' => $this->backups->dir(),
            'passphraseSet' => filled(config('ticket.backup.passphrase')),
            'sodium' => EnvVault::available(),
            'settings' => [
                'backup_enabled' => (bool) $this->settings->get('backup_enabled', true),
                'backup_time' => (string) $this->settings->get('backup_time', '02:30'),
                'backup_keep' => (int) $this->settings->get('backup_keep', 14),
            ],
            'uploadLimit' => self::uploadLimitMb(),
        ]);
    }

    public function updateSettings(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'backup_enabled' => ['boolean'],
            'backup_time' => ['required', 'regex:/^([01]\d|2[0-3]):[0-5]\d$/'],
            'backup_keep' => ['required', 'integer', 'min:1', 'max:365'],
        ]);

        $this->settings->set('backup_enabled', $request->boolean('backup_enabled'));
        $this->settings->set('backup_time', $data['backup_time']);
        $this->settings->set('backup_keep', (int) $data['backup_keep']);
        $this->audit('backup.settings', null, $data);

        return $this->done('admin.backups.index', __('admin.saved'));
    }

    public function store(): RedirectResponse
    {
        try {
            $path = $this->backups->create();
        } catch (Throwable $e) {
            return back()->withErrors(['backup' => __('admin.backups.failed', ['error' => $e->getMessage()])]);
        }

        $this->audit('backup.created', basename($path));

        return $this->done('admin.backups.index', __('admin.backups.created', ['name' => basename($path)]));
    }

    public function download(Request $request, string $name): BinaryFileResponse|RedirectResponse
    {
        $this->confirmPassword($request, "download-{$name}");
        $path = $this->find($name);
        $this->audit('backup.downloaded', $name);

        return response()->download($path, $name, ['Content-Type' => 'application/zip', 'Cache-Control' => 'no-store']);
    }

    public function destroy(string $name): RedirectResponse
    {
        @unlink($this->find($name));
        $this->audit('backup.deleted', $name);

        return $this->done('admin.backups.index', __('admin.deleted'));
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['backup' => ['required', 'file', 'max:'.(self::uploadLimitMb() * 1024)]]);
        $file = $request->file('backup');

        try {
            $name = $this->backups->import($file->getRealPath(), $file->getClientOriginalName());
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['backup' => $e->getMessage()]);
        }

        $this->audit('backup.uploaded', $name);

        return $this->done('admin.backups.index', __('admin.backups.uploaded', ['name' => $name]));
    }

    public function restore(Request $request, string $name): RedirectResponse
    {
        $request->validate([
            'confirm' => ['required', 'in:RESTORE'],
            'passphrase' => ['nullable', 'string', 'max:500'],
            'with_env' => ['boolean'],
        ], ['confirm.in' => __('admin.backups.type_restore')]);

        $this->confirmPassword($request, "restore-{$name}");
        $path = $this->find($name);
        $this->audit('backup.restore_started', $name, ['with_env' => $request->boolean('with_env')]);

        try {
            $result = $this->backups->restore($path, $request->input('passphrase'), $request->boolean('with_env'));
        } catch (Throwable $e) {
            return back()->withErrors(["restore-{$name}" => $e->getMessage()]);
        }

        $this->audit('backup.restored', $name, ['safety' => $result['safety'] ? basename($result['safety']) : null]);

        // Restored user ids may belong to someone else now: never keep this session.
        Auth::guard('web')->forgetUser();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('admin.backups.restored', [
            'name' => $name,
            'safety' => $result['safety'] ? basename($result['safety']) : '-',
        ]));
    }

    private function find(string $name): string
    {
        try {
            return $this->backups->path($name);
        } catch (Throwable) {
            abort(404);
        }
    }

    public static function uploadLimitMb(): int
    {
        $bytes = fn (string $v) => (int) $v * match (strtolower(substr(trim($v), -1))) { 'g' => 1073741824, 'm' => 1048576, 'k' => 1024, default => 1 };
        $limits = array_filter([$bytes((string) ini_get('upload_max_filesize')), $bytes((string) ini_get('post_max_size'))]);

        return max(1, intdiv($limits ? min($limits) : 2097152, 1048576));
    }
}
