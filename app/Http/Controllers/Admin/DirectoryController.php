<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Directory\Directory;
use App\Auth\Directory\DirectoryException;
use App\Auth\Directory\DirectorySettings;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Sign-in through Active Directory / LDAP: the server, the service account
 * and which directory groups may sign in (with their role and helpdesk groups).
 * The service account password is write-only.
 */
class DirectoryController extends AdminController
{
    public function edit(DirectorySettings $config): View
    {
        $mappings = old('mappings', $config->mappings());

        return view('admin.directory.edit', [
            'config' => $config->all(),
            'hasBindPassword' => $config->hasBindPassword(),
            'mappings' => array_values(array_merge($mappings, array_fill(0, 2, ['group_dn' => '', 'role_id' => null, 'group_ids' => []]))),
            'roles' => Role::where('kind', 'staff')->get()->sortBy(fn (Role $r) => [$r->isSystem() ? 0 : 1, $r->id])->pluck('name', 'id'),
            'groups' => Group::orderBy('name')->get(['id', 'name', 'icon']),
            'extension' => function_exists('ldap_connect'),
            'accounts' => User::where('auth_source', 'directory')->count(),
        ]);
    }

    public function update(Request $request, DirectorySettings $config): RedirectResponse
    {
        $data = $request->validate([
            'enabled' => ['boolean'],
            'type' => ['required', Rule::in(array_keys(DirectorySettings::PRESETS))],
            'host' => ['nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.\-:\[\]]+$/'],
            'port' => ['required', 'integer', 'min:1', 'max:65535'],
            'encryption' => ['required', Rule::in(DirectorySettings::ENCRYPTIONS)],
            'base_dn' => ['nullable', 'string', 'max:500'],
            'bind_dn' => ['nullable', 'string', 'max:500'],
            'bind_password' => ['nullable', 'string', 'max:500'],
            'clear_bind_password' => ['boolean'],
            'user_filter' => ['required', 'string', 'max:500', 'regex:/^\(.*\)$/s'],
            'login_attribute' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9-]*$/'],
            'email_attribute' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9-]*$/'],
            'name_attribute' => ['required', 'string', 'max:64', 'regex:/^[A-Za-z][A-Za-z0-9-]*$/'],
            'mappings' => ['array', 'max:50'],
            'mappings.*.group_dn' => ['nullable', 'string', 'max:500'],
            'mappings.*.role_id' => ['nullable', 'integer'],
            'mappings.*.group_ids' => ['array'],
            'mappings.*.group_ids.*' => ['integer', 'exists:groups,id'],
        ]);

        $staffRoles = Role::where('kind', 'staff')->pluck('id')->all();
        $mappings = [];
        $errors = [];
        foreach ((array) ($data['mappings'] ?? []) as $i => $mapping) {
            $dn = trim((string) ($mapping['group_dn'] ?? ''));
            if ($dn === '') {
                continue;
            }
            if (! in_array((int) ($mapping['role_id'] ?? 0), $staffRoles, true)) {
                $errors["mappings.{$i}.role_id"] = __('admin.directory.pick_role');
            }
            $mappings[] = ['group_dn' => $dn, 'role_id' => (int) ($mapping['role_id'] ?? 0), 'group_ids' => array_map('intval', $mapping['group_ids'] ?? [])];
        }

        $enabled = $request->boolean('enabled');
        if ($enabled && (blank($data['host']) || blank($data['base_dn']))) {
            $errors['host'] = __('admin.directory.needs_server');
        }
        if ($enabled && $mappings === []) {
            $errors['mappings'] = __('admin.directory.needs_mapping');
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $config->save([
            'enabled' => $enabled,
            'type' => $data['type'],
            'host' => trim((string) $data['host']),
            'port' => (int) $data['port'],
            'encryption' => $data['encryption'],
            'base_dn' => trim((string) $data['base_dn']),
            'bind_dn' => trim((string) $data['bind_dn']),
            'bind_password' => $request->boolean('clear_bind_password') ? '' : (filled($data['bind_password'] ?? null) ? $data['bind_password'] : null),
            'user_filter' => trim($data['user_filter']),
            'login_attribute' => $data['login_attribute'],
            'email_attribute' => $data['email_attribute'],
            'name_attribute' => $data['name_attribute'],
            'mappings' => $mappings,
        ]);

        $this->audit('directory.updated', null, [
            'enabled' => $enabled, 'host' => $data['host'], 'groups' => array_column($mappings, 'group_dn'),
            'bind_password_changed' => $request->boolean('clear_bind_password') || filled($data['bind_password'] ?? null),
        ]);

        return $this->done('admin.directory.edit', __('admin.saved'));
    }

    /**
     * Tries the saved settings: service account, and optionally a person's sign-in.
     */
    public function test(Request $request, Directory $directory, DirectorySettings $config): RedirectResponse
    {
        $data = $request->validate([
            'test_login' => ['nullable', 'string', 'max:255'],
            'test_password' => ['nullable', 'string', 'max:1000'],
        ]);

        try {
            $lines = [$directory->test()];

            if (filled($data['test_login'] ?? null)) {
                $person = $directory->authenticate($data['test_login'], (string) ($data['test_password'] ?? ''), array_column($config->mappings(), 'group_dn'));
                $lines[] = $person
                    ? __('admin.directory.test_person', ['name' => $person->name, 'email' => $person->email ?: '–', 'groups' => $person->groups ? implode('; ', $person->groups) : __('admin.directory.test_no_groups')])
                    : __('admin.directory.test_person_failed');
            }
        } catch (DirectoryException $e) {
            return back()->withErrors(['test' => $e->getMessage()]);
        }

        $this->audit('directory.tested', null, ['login' => $data['test_login'] ?? null]);

        return back()->with('directory_test', $lines);
    }
}
