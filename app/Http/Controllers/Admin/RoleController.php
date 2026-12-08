<?php

namespace App\Http\Controllers\Admin;

use App\Auth\Permissions;
use App\Models\Role;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Roles and their permissions. The built-in Admin, Agent (key "operator") and Customer roles
 * stay; Admin always has every staff permission except the opt-in ones (the
 * audit log), which are ticked like on any role. New roles are staff roles.
 */
class RoleController extends AdminController
{
    public function index(): View
    {
        return view('admin.roles.index', [
            'roles' => Role::query()->withCount('users')->get()
                ->sortBy(fn (Role $r) => [$r->isSystem() ? 0 : 1, $r->isSystem() ? $r->id : mb_strtolower($r->name)])->values(),
        ]);
    }

    public function create(): View
    {
        return $this->form(new Role(['kind' => 'staff', 'permissions' => Permissions::OPERATOR_DEFAULTS]));
    }

    public function store(Request $request): RedirectResponse
    {
        $role = new Role(['kind' => 'staff']);
        $data = $this->validated($request, $role);
        $role->fill($data)->save();
        $this->audit('role.created', $role, ['name' => $role->name, 'permissions' => $role->permissions]);

        return $this->done('admin.roles.index', __('admin.saved'));
    }

    public function edit(Role $role): View
    {
        return $this->form($role);
    }

    public function update(Request $request, Role $role): RedirectResponse
    {
        $data = $this->validated($request, $role);
        $before = $role->grants();
        $role->fill($data)->save();
        $this->audit('role.updated', $role, [
            'name' => $role->name,
            'added' => array_values(array_diff($role->grants(), $before)),
            'removed' => array_values(array_diff($before, $role->grants())),
        ]);

        return $this->done('admin.roles.index', __('admin.saved'));
    }

    public function destroy(Role $role): RedirectResponse
    {
        if ($role->isSystem()) {
            return back()->withErrors(['role' => __('admin.roles.system_locked')]);
        }

        if ($role->users()->exists()) {
            return back()->withErrors(['role' => __('admin.roles.in_use', ['name' => $role->name])]);
        }

        $role->delete();
        $this->audit('role.deleted', $role, ['name' => $role->name]);

        return $this->done('admin.roles.index', __('admin.roles.deleted', ['name' => $role->name]));
    }

    private function form(Role $role): View
    {
        return view('admin.roles.form', [
            'role' => $role,
            'groups' => Permissions::groups($role->kind),
            'granted' => $role->grants(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, Role $role): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100', Rule::unique('roles', 'name')->ignore($role)],
            'permissions' => ['array'],
            'permissions.*' => ['string', Rule::in(Permissions::forKind($role->kind))],
        ], ['name.unique' => __('admin.roles.name_taken')]);

        // The admin role always has everything; only the opt-in permissions can be chosen.
        $choosable = $role->isAdmin() ? Permissions::OPT_IN : Permissions::forKind($role->kind);
        $permissions = array_values(array_intersect($choosable, $data['permissions'] ?? []));

        // Nobody but an admin grants a permission they do not have themselves.
        $user = $request->user();
        $added = array_diff($permissions, $role->grants());
        if (! $user->isAdmin() && array_diff($added, $user->permissions())) {
            throw ValidationException::withMessages(['permissions' => __('admin.roles.not_yours')]);
        }

        return ['name' => $data['name'], 'permissions' => $permissions];
    }
}
