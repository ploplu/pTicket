<?php

namespace App\Http\Controllers\Admin;

use App\Models\NotificationTemplate;
use App\Models\Queue;
use App\Models\Theme;
use App\Support\Captcha\ProofOfWork;
use App\Support\MailTemplates;
use App\Support\Placeholders;
use App\Support\Settings;
use App\Support\Translations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration → Customer portal → Portal settings: the language, the public
 * start page and request form, ticket links in answers, the portal mails and the captcha.
 */
class PortalSettingsController extends AdminController
{
    public function __construct(
        private readonly Settings $settings,
        private readonly ProofOfWork $captcha,
        private readonly Translations $translations,
    ) {}

    public function edit(): View
    {
        $s = $this->settings;

        return view('admin.portal.edit', [
            'values' => [
                'public_portal' => (bool) $s->get('public_portal', true),
                'portal_theme_id' => $s->get('portal_theme_id'),
                'webform_confirm' => (bool) $s->get('webform_confirm', true),
                'portal_links' => (bool) $s->get('portal_links', true),
                'magic_link_days' => (int) $s->get('magic_link_days', 30),
                'captcha_forms' => $this->captcha->forms(),
                'captcha_level' => $this->captcha->level(),
                'portal_default_locale' => $this->translations->defaultLocale(),
                'portal_browser_locale' => (bool) $s->get('portal_browser_locale', true),
            ] + app(MailTemplates::class)->ids(),
            'locales' => $this->translations->locales(),
            'templates' => NotificationTemplate::orderBy('name')->pluck('name', 'id'),
            'topics' => Queue::forPortal(),
            'themes' => Theme::orderBy('name')->pluck('name', 'id'),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'public_portal' => ['boolean'],
            'portal_theme_id' => ['nullable', 'integer', 'exists:themes,id'],
            'webform_confirm' => ['boolean'],
            'portal_links' => ['boolean'],
            'magic_link_days' => ['required', 'integer', 'min:1', 'max:365'],
            'captcha_forms' => ['array'],
            'captcha_forms.*' => [Rule::in(ProofOfWork::FORMS)],
            'captcha_level' => ['required', Rule::in(array_keys(ProofOfWork::LEVELS))],
            'portal_default_locale' => ['nullable', 'string', Rule::in(array_keys($this->translations->locales()))],
            'portal_browser_locale' => ['boolean'],
            ...array_fill_keys(array_keys(MailTemplates::SLOTS), ['nullable', 'integer', 'exists:notification_templates,id']),
        ]);

        // Portal mails: each template must contain its link, or the mail is useless.
        $slotTemplates = [];
        foreach (MailTemplates::SLOTS as $slot => $link) {
            $template = isset($data[$slot]) ? NotificationTemplate::find($data[$slot]) : null;
            if ($template && ! Placeholders::uses($template->body, $link)) {
                throw ValidationException::withMessages([$slot => __('admin.settings.template_needs_link', ['placeholder' => '{{'.$link.'}}'])]);
            }
            $slotTemplates[$slot] = $template?->id;
        }

        $values = [
            'public_portal' => $request->boolean('public_portal'),
            'portal_theme_id' => isset($data['portal_theme_id']) ? (int) $data['portal_theme_id'] : null,
            'webform_confirm' => $request->boolean('webform_confirm'),
            'portal_links' => $request->boolean('portal_links'),
            'magic_link_days' => (int) $data['magic_link_days'],
            'captcha_forms' => array_values(array_intersect(ProofOfWork::FORMS, $data['captcha_forms'] ?? [])),
            'captcha_level' => $data['captcha_level'],
            'portal_default_locale' => $data['portal_default_locale'] ?? $this->translations->defaultLocale(),
            'portal_browser_locale' => $request->boolean('portal_browser_locale', true),
        ] + $slotTemplates;

        $changed = [];
        foreach ($values as $key => $value) {
            if ($this->settings->get($key) !== $value) {
                $this->settings->set($key, $value);
                $changed[] = $key;
            }
        }

        $this->audit('settings.updated', null, ['section' => 'portal', 'changed' => $changed]);

        return $this->done('admin.portal.edit', __('admin.saved'));
    }
}
