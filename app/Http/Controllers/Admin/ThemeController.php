<?php

namespace App\Http\Controllers\Admin;

use App\Models\Theme;
use App\Support\ThemeCss;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use InvalidArgumentException;

/**
 * Admins create themes (usually by copying one), pick the default, and users
 * choose their own on their account page. Built-in themes are read-only.
 */
class ThemeController extends AdminController
{
    public function index(): View
    {
        return view('admin.themes.index', [
            'themes' => Theme::withCount('users')->orderByDesc('is_system')->orderBy('name')->get(),
        ]);
    }

    public function create(Request $request): View
    {
        $source = Theme::find($request->query('from')) ?? Theme::default();
        $theme = new Theme([
            'name' => $source ? __('admin.themes.copy_of', ['name' => $source->name]) : '',
            'variables' => $source?->variables ?? [],
            'custom_css' => $source?->custom_css,
        ]);

        return view('admin.themes.form', ['theme' => $theme]);
    }

    public function store(Request $request): RedirectResponse
    {
        $theme = new Theme($this->validated($request, null));
        $theme->slug = $this->uniqueSlug($theme->name);
        $theme->is_system = false;
        $theme->save();
        $this->audit('theme.created', $theme, ['name' => $theme->name]);

        return redirect()->route('admin.themes.edit', $theme)->with('status', __('admin.saved'));
    }

    public function edit(Theme $theme): View
    {
        abort_if($theme->is_system, 403, __('admin.themes.system_read_only'));

        return view('admin.themes.form', ['theme' => $theme]);
    }

    public function update(Request $request, Theme $theme): RedirectResponse
    {
        abort_if($theme->is_system, 403, __('admin.themes.system_read_only'));

        $theme->update($this->validated($request, $theme));
        $this->audit('theme.updated', $theme, ['name' => $theme->name]);

        return redirect()->route('admin.themes.edit', $theme)->with('status', __('admin.saved'));
    }

    /**
     * Users of a deleted theme fall back to the default (the foreign key nulls theme_id).
     */
    public function destroy(Theme $theme): RedirectResponse
    {
        if ($theme->is_system || $theme->is_default) {
            return back()->withErrors(['theme' => __('admin.themes.cannot_delete')]);
        }

        $theme->delete();
        $this->audit('theme.deleted', $theme, ['name' => $theme->name]);

        return $this->done('admin.themes.index', __('admin.deleted'));
    }

    public function makeDefault(Theme $theme): RedirectResponse
    {
        DB::transaction(function () use ($theme) {
            Theme::where('is_default', true)->whereKeyNot($theme->id)->get()->each->update(['is_default' => false]);
            $theme->update(['is_default' => true]);
        });
        $this->audit('theme.default', $theme, ['name' => $theme->name]);

        return $this->done('admin.themes.index', __('admin.themes.default_set', ['name' => $theme->name]));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?Theme $theme): array
    {
        $rules = [
            'name' => ['required', 'string', 'max:60', Rule::unique('themes', 'name')->ignore($theme)],
            'radius' => ['required', 'integer', 'min:0', 'max:24'],
            'font' => ['required', Rule::in(array_keys(Theme::FONTS))],
            'custom_css' => ['nullable', 'string', 'max:'.ThemeCss::MAX_LENGTH],
        ];

        foreach (Theme::COLORS as $color) {
            $rules["colors.{$color}"] = ['required', 'regex:/^#[0-9a-fA-F]{6}$/'];
        }

        $data = $request->validate($rules, ['colors.*.regex' => __('admin.themes.bad_color')]);

        try {
            $css = filled($data['custom_css'] ?? null) ? app(ThemeCss::class)->sanitize($data['custom_css']) : null;
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['custom_css' => $e->getMessage()]);
        }

        return [
            'name' => $data['name'],
            'variables' => array_map('strtolower', $data['colors']) + ['radius' => (int) $data['radius'], 'font' => $data['font']],
            'custom_css' => $css ?: null,
        ];
    }

    private function uniqueSlug(string $name): string
    {
        $base = Str::slug($name) ?: 'theme';
        $slug = $base;

        for ($i = 2; Theme::where('slug', $slug)->exists(); $i++) {
            $slug = "{$base}-{$i}";
        }

        return $slug;
    }
}
