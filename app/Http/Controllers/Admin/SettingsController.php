<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\GeoCommand;
use App\Http\Middleware\CountryFilter;
use App\Models\Queue;
use App\Support\Installer;
use App\Support\Settings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use RuntimeException;

class SettingsController extends AdminController
{
    public function __construct(private readonly Settings $settings) {}

    public function edit(): View
    {
        $s = $this->settings;

        return view('admin.settings', [
            'values' => [
                'app_name' => $s->get('app_name', config('app.name')),
                'timezone' => $s->get('timezone', config('ticket.timezone')),
                'maintenance_mode' => (bool) $s->get('maintenance_mode', false),
                'mfa_remember_days' => (int) $s->get('mfa_remember_days', 7),
                'geo_mode' => $s->get('geo_mode', 'off'),
                'geo_countries' => implode(', ', (array) $s->get('geo_countries', [])),
                'geo_ip_allowlist' => implode("\n", (array) $s->get('geo_ip_allowlist', [])),
                'geo_allow_unknown' => (bool) $s->get('geo_allow_unknown', true),
                'default_queue_id' => $s->get('default_queue_id'),
                'prefilter_spam_target' => (string) $s->get('prefilter_spam_target', 'trash'),
                'prefilter_newsletter_target' => (string) $s->get('prefilter_newsletter_target', 'default'),
            ],
            'hasLogo' => (bool) $s->get('logo_path'),
            'queues' => Queue::tree(),
            'geoDatabase' => is_file((string) config('ticket.geoip.database')),
        ]);
    }

    public function update(Request $request, Installer $installer, CountryFilter $countryFilter): RedirectResponse
    {
        $targets = fn () => ['required', 'string', function (string $attribute, string $value, \Closure $fail) {
            if (! in_array($value, ['trash', 'default'], true) && ! (ctype_digit($value) && Queue::whereKey((int) $value)->exists())) {
                $fail(__('validation.in', ['attribute' => $attribute]));
            }
        }];

        $data = $request->validate([
            'app_name' => ['required', 'string', 'max:60'],
            'logo' => ['nullable', 'file', 'mimes:'.implode(',', config('ticket.logo_mimes')), 'max:'.config('ticket.logo_max_kb')],
            'remove_logo' => ['boolean'],
            'timezone' => ['required', 'timezone:all'],
            'maintenance_mode' => ['boolean'],
            'mfa_remember_days' => ['required', 'integer', 'min:0', 'max:90'],
            'geo_mode' => ['required', 'in:off,allow,deny'],
            'geo_countries' => ['nullable', 'string', 'max:1000'],
            'geo_ip_allowlist' => ['nullable', 'string', 'max:5000'],
            'geo_allow_unknown' => ['boolean'],
            'default_queue_id' => ['nullable', 'integer', 'exists:queues,id'],
            'prefilter_spam_target' => $targets(),
            'prefilter_newsletter_target' => $targets(),
        ]);

        $countries = $this->countries((string) ($data['geo_countries'] ?? ''));
        $allowlist = $this->allowlist((string) ($data['geo_ip_allowlist'] ?? ''));

        if ($data['geo_mode'] === 'allow' && ! $countries) {
            throw ValidationException::withMessages(['geo_countries' => __('admin.settings.geo_allow_needs_countries')]);
        }

        $geo = [
            'geo_mode' => $data['geo_mode'],
            'geo_countries' => $countries,
            'geo_ip_allowlist' => $allowlist,
            'geo_allow_unknown' => $request->boolean('geo_allow_unknown'),
        ];

        // Refuse a filter that would block the admin making the change.
        if (! $countryFilter->allows((string) $request->ip(), $geo)) {
            throw ValidationException::withMessages(['geo_mode' => __('admin.settings.geo_lockout', ['ip' => $request->ip()])]);
        }

        if ($request->hasFile('logo')) {
            try {
                $installer->storeLogo($request->file('logo'), $this->settings);
            } catch (RuntimeException $e) {
                throw ValidationException::withMessages(['logo' => $e->getMessage()]);
            }
        } elseif ($request->boolean('remove_logo') && ($path = $this->settings->get('logo_path'))) {
            Storage::disk('local')->delete($path);
            $this->settings->set('logo_path', null);
            $this->settings->set('logo_version', time());
        }

        $values = $geo + [
            'app_name' => $data['app_name'],
            'timezone' => $data['timezone'],
            'maintenance_mode' => $request->boolean('maintenance_mode'),
            'mfa_remember_days' => (int) $data['mfa_remember_days'],
            'default_queue_id' => isset($data['default_queue_id']) ? (int) $data['default_queue_id'] : null,
            'prefilter_spam_target' => $data['prefilter_spam_target'],
            'prefilter_newsletter_target' => $data['prefilter_newsletter_target'],
        ];

        $changed = [];
        foreach ($values as $key => $value) {
            if ($this->settings->get($key) !== $value) {
                $this->settings->set($key, $value);
                $changed[] = $key;
            }
        }

        $this->audit('settings.updated', null, ['changed' => $changed, 'logo' => $request->hasFile('logo') ? 'uploaded' : ($request->boolean('remove_logo') ? 'removed' : null)]);

        return $this->done('admin.settings', __('admin.saved'));
    }

    /**
     * @return list<string>
     */
    private function countries(string $input): array
    {
        $codes = array_values(array_unique(array_filter(array_map(
            fn ($c) => strtoupper(trim($c)),
            preg_split('/[\s,;]+/', $input) ?: [],
        ))));

        foreach ($codes as $code) {
            if (! preg_match('/^[A-Z]{2}$/', $code)) {
                throw ValidationException::withMessages(['geo_countries' => __('admin.settings.bad_country', ['code' => $code])]);
            }
        }

        return $codes;
    }

    /**
     * @return list<string>
     */
    private function allowlist(string $input): array
    {
        $ranges = array_values(array_unique(array_filter(array_map('trim', preg_split('/[\s,;]+/', $input) ?: []))));

        foreach ($ranges as $range) {
            if (! GeoCommand::isValidRange($range)) {
                throw ValidationException::withMessages(['geo_ip_allowlist' => __('admin.settings.bad_range', ['range' => $range])]);
            }
        }

        return $ranges;
    }
}
