<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/**
 * Base for the admin panel controllers: every change goes to the audit log
 * (database and `admin` log file) with who did it and from where.
 */
abstract class AdminController extends Controller
{
    /**
     * @param  array<string, mixed>  $context  never pass secrets
     */
    protected function audit(string $action, Model|string|null $subject = null, array $context = []): void
    {
        app(Audit::class)->record($action, $subject, $context);
    }

    /**
     * Re-checks the admin's own password before a far-reaching action.
     */
    protected function confirmPassword(Request $request, string $errorBag): void
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check((string) $request->input('password'), (string) $request->user()->password)) {
            throw ValidationException::withMessages([$errorBag => __('admin.backups.wrong_password')]);
        }
    }

    /**
     * Redirect with a flash message.
     */
    protected function done(string $route, string $message, mixed $parameters = []): \Illuminate\Http\RedirectResponse
    {
        return redirect()->route($route, $parameters)->with('status', $message);
    }
}
