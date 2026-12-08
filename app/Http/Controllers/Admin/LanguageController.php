<?php

namespace App\Http\Controllers\Admin;

use App\Models\Queue;
use App\Models\TicketStatus;
use App\Support\Settings;
use App\Support\Translations;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Administration → Languages: which languages the public portal offers and
 * the translation of its texts. English is the source and always offered.
 */
class LanguageController extends AdminController
{
    public function __construct(
        private readonly Translations $translations,
        private readonly Settings $settings,
    ) {}

    public function index(): View
    {
        $content = $this->contentSources();

        return view('admin.languages.index', [
            'locales' => $this->translations->locales(),
            'default' => $this->translations->defaultLocale(),
            'completion' => collect($this->translations->locales())
                ->mapWithKeys(fn ($name, $code) => [$code => $this->translations->completion($code, $content)]),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'name' => ['required', 'string', 'max:40'],
        ], ['code.regex' => __('admin.languages.code_invalid')]);

        $locales = $this->extraLocales();
        if ($data['code'] === Translations::SOURCE || isset($locales[$data['code']])) {
            throw ValidationException::withMessages(['code' => __('admin.languages.exists')]);
        }

        $locales[$data['code']] = trim($data['name']);
        $this->settings->set('portal_locales', $locales);
        $this->audit('language.added', $data['code'], ['name' => $data['name']]);

        return $this->done('admin.languages.edit', __('admin.languages.added', ['name' => $data['name']]), ['locale' => $data['code']]);
    }

    /**
     * Changes a language's code and name; its texts and every reference move along.
     */
    public function rename(Request $request, string $locale): RedirectResponse
    {
        $locales = $this->extraLocales();
        abort_unless(isset($locales[$locale]), 404);

        $data = $request->validate([
            'code' => ['required', 'string', 'max:10', 'regex:/^[a-z]{2,3}(_[A-Z]{2})?$/'],
            'name' => ['required', 'string', 'max:40'],
        ], ['code.regex' => __('admin.languages.code_invalid')]);

        if ($data['code'] !== $locale && ($data['code'] === Translations::SOURCE || isset($locales[$data['code']]))) {
            throw ValidationException::withMessages(['code' => __('admin.languages.exists')]);
        }

        $this->translations->rename($locale, $data['code'], trim($data['name']));
        $this->audit('language.renamed', $locale, ['code' => $data['code'], 'name' => $data['name']]);

        return $this->done('admin.languages.edit', __('admin.saved'), ['locale' => $data['code']]);
    }

    public function setDefault(Request $request): RedirectResponse
    {
        $data = $request->validate(['locale' => ['required', 'string']]);
        abort_unless($this->translations->enabled($data['locale']), 404);

        $this->settings->set('portal_default_locale', $data['locale']);
        $this->audit('language.default', $data['locale']);

        return $this->done('admin.languages.index', __('admin.saved'));
    }

    public function destroy(string $locale): RedirectResponse
    {
        $locales = $this->extraLocales();
        abort_unless(isset($locales[$locale]), 404);

        unset($locales[$locale]);
        $this->settings->set('portal_locales', $locales);
        if ($this->settings->get('portal_default_locale') === $locale) {
            $this->settings->set('portal_default_locale', Translations::SOURCE);
        }
        $this->translations->deleteLocale($locale);
        $this->audit('language.removed', $locale);

        return $this->done('admin.languages.index', __('admin.languages.removed'));
    }

    public function edit(string $locale): View
    {
        abort_unless($this->translations->enabled($locale), 404);

        $sections = [];
        foreach (Translations::GROUPS as $group) {
            $sections[$group] = $this->translations->source($group);
        }
        $sections[Translations::CONTENT] = $this->contentSources();

        return view('admin.languages.edit', [
            'locale' => $locale,
            'name' => $this->translations->locales()[$locale],
            'sections' => $sections,
            'values' => collect(array_keys($sections))->mapWithKeys(fn ($group) => [$group => $this->translations->overrides($locale, $group)]),
            'labels' => $this->contentLabels(),
        ]);
    }

    public function update(Request $request, string $locale, string $group): RedirectResponse
    {
        abort_unless($this->translations->enabled($locale), 404);
        abort_unless(in_array($group, [...Translations::GROUPS, Translations::CONTENT], true), 404);

        $source = $group === Translations::CONTENT ? $this->contentSources() : $this->translations->source($group);
        $input = (array) $request->input('t', []);
        $values = [];
        $errors = [];

        foreach ($source as $key => $original) {
            // Field names cannot contain dots: the form uses "~" instead.
            $value = trim((string) ($input[str_replace('.', '~', $key)] ?? ''));

            if (mb_strlen($value) > 5000) {
                $errors["t.{$key}"] = __('validation.max.string', ['attribute' => $key, 'max' => 5000]);

                continue;
            }

            // A translation must keep the :placeholders, or the text breaks when it is used.
            if ($value !== '' && $group !== Translations::CONTENT
                && Translations::placeholders($value) !== Translations::placeholders((string) $original)) {
                $errors["t.{$key}"] = __('admin.languages.placeholders', ['list' => implode(' ', Translations::placeholders((string) $original))]);

                continue;
            }

            $values[$key] = $value;
        }

        if ($errors) {
            throw ValidationException::withMessages($errors)->redirectTo(route('admin.languages.edit', $locale).'#'.$group);
        }

        $this->translations->save($locale, $group, $values);
        $this->audit('language.translated', $locale, ['group' => $group, 'filled' => count(array_filter($values))]);

        return redirect()->to(route('admin.languages.edit', $locale).'#'.$group)->with('status', __('admin.saved'));
    }

    /**
     * Content that should be translated: names and descriptions of the queues
     * offered on the portal, and status names. Key => original text.
     *
     * @return array<string, string>
     */
    private function contentSources(): array
    {
        $sources = [];

        foreach (Queue::forPortal() as $queue) {
            $sources["queue.{$queue->id}.name"] = $queue->name;
            if (filled($queue->description)) {
                $sources["queue.{$queue->id}.description"] = $queue->description;
            }
        }

        foreach (TicketStatus::orderBy('position')->get() as $status) {
            $sources["status.{$status->id}.name"] = $status->name;
        }

        foreach (\App\Models\PortalLink::where('active', true)->orderBy('position')->get() as $link) {
            $sources["portal_link.{$link->id}.label"] = $link->label;
        }

        return $sources;
    }

    /**
     * Readable labels for content keys ("Queue: Billing — description").
     *
     * @return array<string, string>
     */
    private function contentLabels(): array
    {
        $labels = [];

        foreach ($this->contentSources() as $key => $original) {
            [$type, , $field] = explode('.', $key);
            $labels[$key] = __('admin.languages.content_'.$type).' · '.__('admin.languages.field_'.$field);
        }

        return $labels;
    }

    /**
     * @return array<string, string>
     */
    private function extraLocales(): array
    {
        return array_diff_key($this->translations->locales(), [Translations::SOURCE => true]);
    }
}
