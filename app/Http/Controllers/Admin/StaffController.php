<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Models\Group;
use App\Models\Role;
use App\Models\User;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Admins and operators. Accounts are deactivated rather than deleted so
 * ticket history keeps its authors. At least one active admin always remains.
 */
class StaffController extends AdminController
{
    public const PER_PAGE = 25;

    /**
     * One tab per role (admin | operator), each paginated on its own.
     */
    public function index(Request $request): View
    {
        $role = UserType::tryFrom((string) $request->query('role'));
        $role = in_array($role, [UserType::Admin, UserType::Operator], true) ? $role : UserType::Admin;

        $counts = User::whereIn('type', [UserType::Admin, UserType::Operator])
            ->selectRaw('type, count(*) as total')->groupBy('type')->pluck('total', 'type');

        return view('admin.staff.index', [
            'role' => $role,
            'counts' => [
                UserType::Admin->value => (int) ($counts[UserType::Admin->value] ?? 0),
                UserType::Operator->value => (int) ($counts[UserType::Operator->value] ?? 0),
            ],
            'users' => User::where('type', $role)
                ->with(['groups', 'role'])
                ->orderByDesc('is_active')
                ->orderBy('name')
                ->orderBy('id')
                ->paginate(self::PER_PAGE)
                ->withQueryString(),
        ]);
    }

    public function create(Request $request, Settings $settings): View
    {
        // Preselect the role of the tab the admin came from; operators by default.
        $role = $request->query('role') === UserType::Admin->value ? UserType::Admin : UserType::Operator;

        return $this->form((new User)->forceFill([
            'type' => $role,
            'role_id' => Role::system($role->value)?->id,
            'mfa_remember_days' => (int) $settings->get('mfa_remember_days', 7),
        ]));
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $this->validated($request, null);
        $this->guardPromotion($request, $this->attributes($data));

        $user = DB::transaction(function () use ($data) {
            $user = new User;
            $user->forceFill($this->attributes($data) + ['email' => $data['email']]);
            if (! empty($data['password'])) {
                $user->password = $data['password'];
            }
            $user->save();
            $user->groups()->sync($data['groups'] ?? []);

            return $user;
        });

        $this->audit('staff.created', $user, ['email' => $user->email, 'type' => $user->type->value, 'role' => $user->role?->name]);

        if ($request->boolean('send_link')) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        return $this->done('admin.staff.index', $request->boolean('send_link') ? __('admin.staff.created_link_sent', ['email' => $user->email]) : __('admin.saved'), ['role' => $user->type->value]);
    }

    public function edit(User $user): View
    {
        $this->ensureStaff($user);

        return $this->form($user->load('groups'));
    }

    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureStaff($user);
        $data = $this->validated($request, $user);
        $attributes = $this->attributes($data);

        $this->guardPromotion($request, $attributes);
        $this->guardAdmins($request, $user, $attributes['type'], $attributes['is_active']);

        DB::transaction(function () use ($user, $data, $attributes) {
            $user->forceFill($attributes + ['email' => $data['email']]);
            // A directory account never gets a local password.
            if (! empty($data['password']) && ! $user->usesDirectory()) {
                $user->password = $data['password'];
                $user->setRememberToken(null);
            }
            $user->save();
            $user->groups()->sync($data['groups'] ?? []);

            if (! empty($data['password']) || ! $user->is_active) {
                $user->trustedDevices()->delete();
            }
        });

        $this->audit('staff.updated', $user, [
            'email' => $user->email, 'type' => $user->type->value, 'role' => $user->role?->name, 'active' => $user->is_active,
            'password_changed' => ! empty($data['password']), 'groups' => $data['groups'] ?? [],
        ]);

        return $this->done('admin.staff.index', __('admin.saved'), ['role' => $user->type->value]);
    }

    /**
     * Clears the user's MFA method so they set it up again at the next sign-in.
     */
    public function resetMfa(User $user): RedirectResponse
    {
        $this->ensureStaff($user);

        $user->forceFill(['mfa_method' => null, 'totp_secret' => null])->save();
        $user->trustedDevices()->delete();
        $this->audit('staff.mfa_reset', $user, ['email' => $user->email]);

        return back()->with('status', __('admin.staff.mfa_reset', ['name' => $user->name]));
    }

    /** Lets the next Microsoft sign-in with the account's address link it anew (e.g. a recreated Microsoft account). */
    public function unlinkMicrosoft(User $user): RedirectResponse
    {
        $this->ensureStaff($user);

        $user->forceFill(['microsoft_oid' => null])->save();
        $this->audit('staff.microsoft_unlinked', $user, ['email' => $user->email]);

        return back()->with('status', __('admin.microsoft.unlinked'));
    }

    public function sendPasswordLink(User $user): RedirectResponse
    {
        $this->ensureStaff($user);

        if ($user->usesDirectory()) {
            return back()->withErrors(['staff' => __('admin.staff.directory_no_password')]);
        }

        $status = Password::broker()->sendResetLink(['email' => $user->email]);
        $this->audit('staff.password_link', $user, ['email' => $user->email, 'result' => $status]);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('status', __('admin.staff.link_sent', ['email' => $user->email]))
            : back()->withErrors(['staff' => __($status)]);
    }

    private function form(User $user): View
    {
        return view('admin.staff.form', [
            'user' => $user,
            'groups' => Group::orderBy('name')->get(),
            // Built-in roles first (admin, operator), then the others by name.
            'roles' => Role::where('kind', 'staff')->orderBy('name')->get()->sortBy(fn (Role $r) => $r->isSystem() ? $r->id : PHP_INT_MAX)->values(),
            'microsoftEnabled' => app(\App\Auth\Microsoft\MicrosoftSettings::class)->enabled(),
        ]);
    }

    /**
     * Only staff accounts are handled here, and only admins handle admin accounts
     * (otherwise "staff:write" alone could take over an admin by changing a password).
     */
    private function ensureStaff(User $user): void
    {
        abort_unless($user->isStaff(), 404);
        abort_if($user->isAdmin() && ! request()->user()->isAdmin(), 403);
    }

    /**
     * Only admins hand out the admin role.
     *
     * @param  array<string, mixed>  $attributes
     */
    private function guardPromotion(Request $request, array $attributes): void
    {
        if ($attributes['type'] === UserType::Admin && ! $request->user()->isAdmin()) {
            throw ValidationException::withMessages(['role_id' => __('admin.staff.admin_only')]);
        }
    }

    /**
     * You cannot demote or deactivate yourself, and the last active admin stays.
     */
    private function guardAdmins(Request $request, User $user, UserType $type, bool $active): void
    {
        $losesAdmin = $user->isAdmin() && $user->is_active && ($type !== UserType::Admin || ! $active);

        if (! $losesAdmin) {
            return;
        }

        if ($user->is($request->user())) {
            throw ValidationException::withMessages(['role_id' => __('admin.staff.not_yourself')]);
        }

        if (User::where('type', UserType::Admin)->where('is_active', true)->whereKeyNot($user->id)->doesntExist()) {
            throw ValidationException::withMessages(['role_id' => __('admin.staff.last_admin')]);
        }
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?User $user): array
    {
        return $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:255', Rule::unique('users', 'email')->ignore($user)],
            'team' => ['nullable', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^\+?[0-9 ()\/.\-]{3,}$/'],
            'role_id' => ['required', 'integer', Rule::exists('roles', 'id')->where('kind', 'staff')],
            'is_active' => ['boolean'],
            'mfa_enabled' => ['boolean'],
            'mfa_remember_days' => ['required', 'integer', 'min:0', 'max:90'],
            'avatar_mode' => ['required', 'in:gravatar,initials'],
            'password' => ['nullable', 'confirmed', PasswordRule::min(12)->letters()->mixedCase()->numbers()],
            'send_link' => ['boolean'],
            'groups' => ['array'],
            'groups.*' => ['integer', 'exists:groups,id'],
        ], ['email.unique' => __('admin.staff.email_taken'), 'phone.regex' => __('admin.staff.phone_invalid')]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function attributes(array $data): array
    {
        return [
            'name' => $data['name'],
            'team' => ($data['team'] ?? null) ?: null,
            'phone' => ($data['phone'] ?? null) ?: null,
            // The admin role makes an admin account; every other staff role an operator account.
            'type' => Role::find($data['role_id'])?->isAdmin() ? UserType::Admin : UserType::Operator,
            'role_id' => (int) $data['role_id'],
            'is_active' => (bool) ($data['is_active'] ?? false),
            'mfa_enabled' => (bool) ($data['mfa_enabled'] ?? false),
            'mfa_remember_days' => (int) $data['mfa_remember_days'],
            'avatar_mode' => $data['avatar_mode'],
        ];
    }
}
