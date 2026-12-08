<?php

namespace App\Http\Controllers\Admin;

use App\Release\GitHubUpdates;
use App\Release\Release;
use App\Release\Updater;
use Illuminate\Foundation\Http\MaintenanceModeBypassCookie;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use Throwable;

/**
 * Administration → Updates: upload a signed package, check it, install it
 * step by step (the browser asks for one step after the other).
 */
class UpdateController extends AdminController
{
    public function __construct(
        private readonly Updater $updater,
        private readonly GitHubUpdates $github,
    ) {}

    public function index(): View
    {
        return view('admin.updates.index', [
            'version' => Release::version(),
            'state' => $this->updater->state(),
            'packages' => $this->updater->packages(),
            'dir' => $this->updater->dir(),
            'uploadLimit' => BackupController::uploadLimitMb(),
            'hasKey' => Release::publicKey() !== null,
            'githubRepo' => $this->github->repo(),
            'githubCheck' => $this->github->lastCheck(),
            'gitCheckout' => GitHubUpdates::isGitCheckout(),
        ]);
    }

    public function checkGitHub(): RedirectResponse
    {
        $check = $this->github->check();

        return isset($check['error'])
            ? back()->withErrors(['github' => $check['error']])
            : redirect()->route('admin.updates.index');
    }

    public function downloadGitHub(): RedirectResponse
    {
        try {
            $state = $this->github->download();
        } catch (Throwable $e) {
            return back()->withErrors(['github' => $e->getMessage()]);
        }

        $this->audit('update.downloaded', $state['package'], ['version' => $state['info']['version'] ?? null]);

        return redirect()->route('admin.updates.index');
    }

    public function upload(Request $request): RedirectResponse
    {
        $request->validate(['package' => ['required', 'file', 'max:'.(BackupController::uploadLimitMb() * 1024)]]);
        $file = $request->file('package');

        try {
            $name = $this->updater->import($file->getRealPath(), $file->getClientOriginalName());
            $state = $this->updater->prepare($name);
        } catch (Throwable $e) {
            throw ValidationException::withMessages(['package' => $e->getMessage()]);
        }

        $this->audit('update.uploaded', $name, ['version' => $state['info']['version'] ?? null]);

        return redirect()->route('admin.updates.index');
    }

    public function check(string $name): RedirectResponse
    {
        try {
            $this->updater->prepare($name);
        } catch (Throwable $e) {
            return back()->withErrors(['packages' => $e->getMessage()]);
        }

        return redirect()->route('admin.updates.index');
    }

    public function destroy(string $name): RedirectResponse
    {
        try {
            $this->updater->delete($name);
        } catch (Throwable $e) {
            return back()->withErrors(['packages' => $e->getMessage()]);
        }
        $this->audit('update.package_deleted', $name);

        return $this->done('admin.updates.index', __('admin.deleted'));
    }

    public function start(Request $request): RedirectResponse
    {
        $this->confirmPassword($request, 'start');

        try {
            $state = $this->updater->start($request->user()->name);
        } catch (Throwable $e) {
            return back()->withErrors(['start' => $e->getMessage()]);
        }

        $this->audit('update.started', $state['package'], ['from' => $state['info']['installed'], 'to' => $state['info']['version']]);

        return redirect()->route('admin.updates.index');
    }

    /** Runs the next step: JSON for the page's script, a redirect without it. */
    public function step(Request $request): JsonResponse|RedirectResponse
    {
        try {
            $state = $this->updater->run();
        } catch (Throwable $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 409)
                : back()->withErrors(['step' => $e->getMessage()]);
        }

        if ($state['status'] === 'done') {
            $this->audit('update.installed', $state['package'], ['from' => $state['info']['installed'], 'to' => $state['info']['version']]);
        } elseif ($state['status'] === 'failed') {
            $this->audit('update.failed', $state['package'], ['step' => $state['failed_step'], 'error' => $state['error']]);
        }

        $response = $request->expectsJson()
            ? response()->json(['status' => $state['status'], 'next' => $state['next'] ?? null, 'progress' => $state['progress'] ?? null])
            : redirect()->route('admin.updates.index');

        // While the site is down for the others, this browser keeps going.
        if (isset($state['secret'])) {
            $response->withCookie(MaintenanceModeBypassCookie::create($state['secret']));
        }

        return $response;
    }

    public function rollback(): RedirectResponse
    {
        try {
            $state = $this->updater->rollback();
        } catch (Throwable $e) {
            return back()->withErrors(['step' => $e->getMessage()]);
        }
        $this->audit('update.rolled_back', $state['package']);

        return redirect()->route('admin.updates.index');
    }

    public function dismiss(): RedirectResponse
    {
        try {
            $this->updater->dismiss();
        } catch (Throwable $e) {
            return back()->withErrors(['step' => $e->getMessage()]);
        }

        return redirect()->route('admin.updates.index');
    }
}
