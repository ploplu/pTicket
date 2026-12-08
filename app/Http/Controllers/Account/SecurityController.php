<?php

namespace App\Http\Controllers\Account;

use App\Auth\Directory\DirectoryLogin;
use App\Http\Controllers\Controller;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\Audit;
use App\Support\Mfa\TrustedDevices;
use App\Support\ThunderbirdAddon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rules\Password;
use Illuminate\View\View;

class SecurityController extends Controller
{
    public function show(Request $request, ThunderbirdAddon $addon): View
    {
        $user = $request->user();

        return view('account.security', [
            'user' => $user,
            'devices' => $user->trustedDevices()->where('expires_at', '>', now())->latest('last_used_at')->get(),
            // Staff only: where the Thunderbird add-on is signed in with this account.
            'addonVersion' => $user->isStaff() ? $addon->version() : null,
            'addonKeys' => $user->isStaff() ? $this->addonKeys($user)->latest()->get()->filter->isActive()->values() : collect(),
        ]);
    }

    public function updatePassword(Request $request): RedirectResponse
    {
        abort_if($request->user()->usesDirectory(), 403, __('account.directory_password'));

        $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()],
        ]);

        $request->user()->forceFill(['password' => $request->input('password')])->save();

        // Sign out every other session that was opened with the old password, the add-on included.
        Auth::guard('web')->logoutOtherDevices($request->input('password'));
        $addons = $this->addonKeys($request->user())->whereNull('revoked_at')->get()->each->revoke();

        return back()->with('status', __($addons->isEmpty() ? 'account.password_updated' : 'account.password_updated_addons'));
    }

    public function signOutAddon(Request $request, ApiKey $key): RedirectResponse
    {
        abort_unless($key->user_id === $request->user()->id && $key->client === ApiKey::CLIENT_THUNDERBIRD, 404);

        $key->revoke();
        app(Audit::class)->record('auth.addon_logout', $key, ['prefix' => $key->key_prefix]);

        return back()->with('status', __('account.addon_signed_out', ['name' => $key->name]));
    }

    private function addonKeys(User $user): Builder
    {
        return ApiKey::with('user')->where('user_id', $user->id)->where('client', ApiKey::CLIENT_THUNDERBIRD);
    }

    public function forgetDevices(Request $request, TrustedDevices $trustedDevices): RedirectResponse
    {
        $trustedDevices->forgetAll($request->user());

        return back()->with('status', __('account.devices_forgotten'));
    }

    /**
     * Clears the second factor; the user enrols again at the next sign-in.
     */
    public function resetMfa(Request $request, TrustedDevices $trustedDevices): RedirectResponse
    {
        $user = $request->user();

        // Directory accounts have no local password: the directory checks it.
        $request->validateWithBag('mfa', ['current_password' => ['required', 'string', 'max:1000', ...($user->usesDirectory() ? [
            function (string $attribute, string $value, \Closure $fail) use ($user) {
                if ($directory = app(DirectoryLogin::class)->attempt((string) $user->directory_username, $value)) {
                    if ($directory instanceof \App\Models\User && $directory->is($user)) {
                        return;
                    }
                }
                $fail(__('validation.current_password'));
            },
        ] : ['current_password'])]]);
        $user->forceFill(['mfa_method' => null, 'totp_secret' => null])->save();
        $trustedDevices->forgetAll($user);

        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', __('account.mfa_reset'));
    }
}
