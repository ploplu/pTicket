<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserType;
use App\Models\ApiKey;
use App\Models\User;
use App\Support\ThunderbirdAddon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * REST API keys. The full key is shown exactly once, right after creation.
 */
class ApiKeyController extends AdminController
{
    public function index(Request $request): Response
    {
        // The page may carry a freshly created key: keep it out of every cache.
        return response()->view('admin.api-keys.index', [
            'keys' => ApiKey::with('user')->orderByRaw('revoked_at is not null')->latest()->get(),
            'staff' => User::whereIn('type', [UserType::Admin, UserType::Operator])->where('is_active', true)->orderBy('name')->get(),
            'plainKey' => $request->session()->get('api_key_plain'),
            'thunderbirdVersion' => app(ThunderbirdAddon::class)->version(),
        ])->header('Cache-Control', 'no-store, private');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'user_id' => ['required', 'integer', Rule::exists('users', 'id')->where(fn ($q) => $q->whereIn('type', ['admin', 'operator'])->where('is_active', true))],
            'scopes' => ['required', 'array', 'min:1'],
            'scopes.*' => [Rule::in(ApiKey::SCOPES)],
            'days' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ]);

        [$key, $plain] = ApiKey::generate(
            User::findOrFail($data['user_id']),
            $data['name'],
            $data['scopes'],
            isset($data['days']) ? now()->addDays((int) $data['days']) : null,
        );

        $this->audit('api_key.created', $key, ['name' => $key->name, 'prefix' => $key->key_prefix, 'user' => $key->user_id, 'scopes' => $key->scopes]);

        // Flashed for the next page only; never stored in plain text.
        return redirect()->route('admin.api-keys.index')->with('api_key_plain', $plain);
    }

    public function revoke(ApiKey $key): RedirectResponse
    {
        if (! $key->revoked_at) {
            $key->revoke();
            $this->audit('api_key.revoked', $key, ['name' => $key->name, 'prefix' => $key->key_prefix]);
        }

        return $this->done('admin.api-keys.index', __('admin.api_keys.revoked', ['name' => $key->name]));
    }
}
