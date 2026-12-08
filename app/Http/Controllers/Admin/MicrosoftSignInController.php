<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Microsoft\MicrosoftLogin;
use App\Auth\Microsoft\MicrosoftSettings;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * "Sign in with Microsoft" for staff: the Entra ID tenant and app registration.
 * The client secret is write-only.
 */
class MicrosoftSignInController extends AdminController
{
    public function edit(MicrosoftSettings $config, MicrosoftLogin $login): View
    {
        $groups = array_values((array) old('groups', $config->groups()));

        return view('admin.microsoft.edit', [
            'config' => $config->all(),
            // Two empty rows to add groups.
            'groups' => array_slice(array_merge($groups, array_fill(0, 2, ['id' => '', 'name' => ''])), 0, max(count($groups), MicrosoftSettings::MAX_GROUPS)),
            'hasSecret' => $config->hasClientSecret(),
            'redirectUri' => $login->redirectUri(),
            'linked' => User::whereNotNull('microsoft_oid')->count(),
        ]);
    }

    public function update(Request $request, MicrosoftSettings $config): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'tenant_id' => ['nullable', 'string', 'regex:'.MicrosoftSettings::GUID],
            'client_id' => ['nullable', 'string', 'regex:'.MicrosoftSettings::GUID],
            'client_secret' => ['nullable', 'string', 'max:500'],
            'groups' => ['array', 'max:'.(MicrosoftSettings::MAX_GROUPS + 2)],
            'groups.*.id' => ['nullable', 'string', 'regex:'.MicrosoftSettings::GUID],
            'groups.*.name' => ['nullable', 'string', 'max:100'],
        ], [
            'tenant_id.regex' => __('admin.microsoft.guid'),
            'client_id.regex' => __('admin.microsoft.guid'),
            'groups.*.id.regex' => __('admin.microsoft.guid'),
        ]);

        $groups = [];
        foreach ((array) ($data['groups'] ?? []) as $group) {
            $id = strtolower(trim((string) ($group['id'] ?? '')));
            if ($id !== '' && ! isset($groups[$id])) {
                $groups[$id] = ['id' => $id, 'name' => trim((string) ($group['name'] ?? ''))];
            }
        }

        if (count($groups) > MicrosoftSettings::MAX_GROUPS) {
            throw ValidationException::withMessages(['groups' => __('admin.microsoft.too_many_groups', ['max' => MicrosoftSettings::MAX_GROUPS])]);
        }

        $enabled = $request->boolean('enabled');
        $secret = filled($data['client_secret'] ?? null) ? trim($data['client_secret']) : null;

        if ($enabled && (blank($data['tenant_id'] ?? null) || blank($data['client_id'] ?? null) || ($secret === null && ! $config->hasClientSecret()))) {
            throw ValidationException::withMessages(['enabled' => __('admin.microsoft.incomplete')]);
        }

        $config->save([
            'enabled' => $enabled,
            'tenant_id' => strtolower(trim((string) ($data['tenant_id'] ?? ''))),
            'client_id' => strtolower(trim((string) ($data['client_id'] ?? ''))),
            'client_secret' => $secret,
            'groups' => array_values($groups),
        ]);

        $this->audit('settings.microsoft_login', null, ['enabled' => $enabled, 'tenant_id' => $data['tenant_id'] ?? null, 'secret_changed' => $secret !== null, 'groups' => array_keys($groups)]);

        return back()->with('status', __('admin.saved'));
    }
}
