<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Directory\DirectoryLogin;
use App\Auth\Microsoft\MicrosoftLogin;
use App\Support\LocalLogin;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Whether staff and customers may sign in with a password stored here.
 */
class SignInController extends AdminController
{
    public function edit(LocalLogin $local, MicrosoftLogin $microsoft, DirectoryLogin $directory): View
    {
        return view('admin.sign-in.edit', [
            'config' => $local->all(),
            'microsoft' => $microsoft->enabled(),
            'directory' => $directory->enabled(),
            // Switched off, but still allowed because staff have no other way in.
            'failOpen' => ! $local->all()['staff'] && $local->staffAllowed(),
        ]);
    }

    public function update(Request $request, LocalLogin $local): RedirectResponse
    {
        $request->validate(['staff' => ['boolean'], 'customers' => ['boolean']]);

        $values = ['staff' => $request->boolean('staff'), 'customers' => $request->boolean('customers')];

        if (! $values['staff'] && ! $local->staffHasOtherMethod()) {
            throw ValidationException::withMessages(['staff' => __('admin.sign_in.needs_other_method')]);
        }

        $local->save($values);
        $this->audit('settings.local_login', null, $values);

        return back()->with('status', __('admin.saved'));
    }
}
