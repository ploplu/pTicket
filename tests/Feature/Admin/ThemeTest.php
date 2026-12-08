<?php

namespace Tests\Feature\Admin;

use App\Models\Theme;

class ThemeTest extends AdminTestCase
{
    /** @return array<string, mixed> */
    private function form(array $overrides = []): array
    {
        $light = Theme::where('slug', 'light')->firstOrFail();

        return $overrides + [
            'name' => 'Company blue',
            'colors' => collect(Theme::COLORS)->mapWithKeys(fn ($c) => [$c => $light->color($c)])->all(),
            'radius' => '4',
            'font' => 'humanist',
            'custom_css' => '.topbar { border-bottom: 3px solid var(--primary); }',
        ];
    }

    public function test_built_in_themes_are_seeded_readable_and_complete(): void
    {
        $themes = Theme::all();
        $this->assertCount(8, $themes);

        foreach ($themes as $theme) {
            $this->assertSame([], $theme->contrastProblems(), "{$theme->name} has contrast problems");
            foreach (Theme::COLORS as $color) {
                $this->assertStringContainsString("--{$color}: #", $theme->css, "{$theme->name} lacks {$color}");
            }
        }

        $this->assertTrue(Theme::where('slug', 'dark')->first()->isDark());
        $this->assertStringContainsString('color-scheme: dark;', Theme::where('slug', 'midnight-purple')->first()->stylesheet());
        $this->assertStringContainsString('color-scheme: light;', Theme::where('slug', 'light')->first()->stylesheet());
    }

    public function test_reseeding_refreshes_built_ins_but_keeps_the_chosen_default(): void
    {
        $dark = Theme::where('slug', 'dark')->firstOrFail();
        $this->asAdmin()->post(route('admin.themes.default', $dark));
        Theme::where('slug', 'light')->update(['variables' => json_encode(['primary' => '#000000'])]);

        (new \Database\Seeders\ThemeSeeder)->run();

        $this->assertSame('dark', Theme::default()->slug);
        $this->assertSame(1, Theme::where('is_default', true)->count());
        $this->assertSame('#2563eb', Theme::where('slug', 'light')->first()->color('primary'));
    }

    public function test_admin_creates_edits_and_deletes_a_theme(): void
    {
        $this->asAdmin()->post(route('admin.themes.store'), $this->form(['colors' => ['primary' => '#0055AA'] + $this->form()['colors']]))
            ->assertSessionHasNoErrors();

        $theme = Theme::where('name', 'Company blue')->firstOrFail();
        $this->assertFalse($theme->is_system);
        $this->assertSame('company-blue', $theme->slug);
        $this->assertSame('#0055aa', $theme->color('primary'));
        $css = $theme->stylesheet();
        $this->assertStringContainsString('--radius: 4px;', $css);
        $this->assertStringContainsString('--font: Seravek', $css);
        $this->assertStringContainsString(".topbar {\n  border-bottom: 3px solid var(--primary);\n}", $css);

        $this->asAdmin()->put(route('admin.themes.update', $theme), $this->form(['custom_css' => 'body { background: url(https://evil.example/x.png) }']))
            ->assertSessionHasErrors('custom_css');
        $this->asAdmin()->put(route('admin.themes.update', $theme), $this->form(['colors' => ['bg' => 'red'] + $this->form()['colors']]))
            ->assertSessionHasErrors('colors.bg');
        $this->asAdmin()->put(route('admin.themes.update', $theme), $this->form(['font' => 'comic-sans']))->assertSessionHasErrors('font');

        $this->operator->forceFill(['theme_id' => $theme->id])->save();
        $this->asAdmin()->delete(route('admin.themes.destroy', $theme))->assertSessionHasNoErrors();
        $this->assertModelMissing($theme);
        $this->assertNull($this->operator->fresh()->theme_id);
    }

    public function test_built_in_and_default_themes_are_protected(): void
    {
        $dark = Theme::where('slug', 'dark')->firstOrFail();

        $this->asAdmin()->get(route('admin.themes.edit', $dark))->assertForbidden();
        $this->asAdmin()->put(route('admin.themes.update', $dark), $this->form())->assertForbidden();
        $this->asAdmin()->delete(route('admin.themes.destroy', $dark))->assertSessionHasErrors('theme');

        // Copying is the way to change one.
        $this->asAdmin()->get(route('admin.themes.create', ['from' => $dark->id]))->assertOk()->assertSee('Dark (copy)')->assertSee($dark->color('bg'));

        $this->asAdmin()->post(route('admin.themes.store'), $this->form())->assertSessionHasNoErrors();
        $custom = Theme::where('name', 'Company blue')->firstOrFail();
        $this->asAdmin()->post(route('admin.themes.default', $custom));
        $this->assertTrue($custom->fresh()->is_default);
        $this->assertSame(1, Theme::where('is_default', true)->count());
        $this->asAdmin()->delete(route('admin.themes.destroy', $custom))->assertSessionHasErrors('theme');
    }

    public function test_users_pick_their_own_theme_and_the_stylesheet_follows(): void
    {
        $sunset = Theme::where('slug', 'sunset')->firstOrFail();
        $light = Theme::where('slug', 'light')->firstOrFail();

        // Default first: the page links a versioned stylesheet of the default theme.
        $this->actingAs($this->customer)->get(route('account.appearance'))->assertOk()->assertSee('Default (Light)');
        $this->actingAs($this->customer)->get(route('home'));
        $this->get(route('theme.css', ['v' => 'x']))
            ->assertOk()
            ->assertHeader('Content-Type', 'text/css; charset=UTF-8')
            ->assertSee('--primary: '.$light->color('primary').';', false);

        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['theme_id' => (string) $sunset->id])->assertSessionHasNoErrors();
        $this->assertSame($sunset->id, $this->customer->fresh()->theme_id);

        $this->actingAs($this->customer->fresh())->get(route('account.appearance'))
            ->assertSee('/theme.css?v='.$sunset->id.'-', false);
        $this->get(route('theme.css', ['v' => $sunset->id]))->assertSee('--primary: '.$sunset->color('primary').';', false);

        // Back to the default, and an unknown id is refused.
        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['theme_id' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->customer->fresh()->theme_id);
        $this->actingAs($this->customer)->put(route('account.appearance.update'), ['theme_id' => '9999'])->assertSessionHasErrors('theme_id');
    }

    public function test_guests_get_the_default_theme_and_editing_bumps_the_url(): void
    {
        $this->post(route('logout'));
        $this->get(route('login'))->assertSee('/theme.css?v='.Theme::default()->id.'-', false);

        $this->asAdmin()->post(route('admin.themes.store'), $this->form())->assertSessionHasNoErrors();
        $theme = Theme::where('name', 'Company blue')->firstOrFail();
        $this->asAdmin()->post(route('admin.themes.default', $theme));

        $before = app(\App\Support\Branding::class)->themeUrl(null);
        $this->travel(5)->seconds();
        $this->asAdmin()->put(route('admin.themes.update', $theme), $this->form(['radius' => '12']))->assertSessionHasNoErrors();
        $this->assertNotSame($before, app(\App\Support\Branding::class)->themeUrl(null));
    }
}
