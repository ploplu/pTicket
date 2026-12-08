<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Admins and operators keep their own display name, team and phone number up
 * to date (used in signatures as {{agent.name}}, {{agent.team}} and {{agent.phone}}).
 */
class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('account.profile', ['user' => $request->user()]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'team' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()\/.\-]{3,}$/'],
        ], ['phone.regex' => __('admin.staff.phone_invalid')]);

        $request->user()->forceFill([
            'name' => $data['name'],
            'team' => ($data['team'] ?? null) ?: null,
            'phone' => ($data['phone'] ?? null) ?: null,
        ])->save();

        return redirect()->route('account.profile')->with('status', __('account.profile_saved'));
    }
}
