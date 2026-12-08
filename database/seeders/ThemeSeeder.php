<?php

namespace Database\Seeders;

use App\Models\Theme;
use Illuminate\Database\Seeder;

/**
 * The eight built-in themes. A theme only overrides the CSS custom properties
 * declared in public/css/app.css, so layout stays identical across themes.
 * Built-in themes cannot be edited in the admin panel, only copied.
 */
class ThemeSeeder extends Seeder
{
    public const THEMES = [
        'light' => ['Light', [
            'bg' => '#f5f6f8', 'surface' => '#ffffff', 'surface-2' => '#f0f2f5', 'border' => '#dde1e6',
            'text' => '#1f2933', 'text-muted' => '#616e7c', 'primary' => '#2563eb', 'primary-contrast' => '#ffffff',
            'accent' => '#7c3aed', 'danger' => '#dc2626', 'warning' => '#d97706', 'success' => '#16a34a',
        ]],
        'dark' => ['Dark', [
            'bg' => '#111418', 'surface' => '#1a1f25', 'surface-2' => '#232a32', 'border' => '#2f3842',
            'text' => '#e6e9ed', 'text-muted' => '#9aa5b1', 'primary' => '#60a5fa', 'primary-contrast' => '#0b1220',
            'accent' => '#a78bfa', 'danger' => '#f87171', 'warning' => '#fbbf24', 'success' => '#4ade80',
        ]],
        'ocean' => ['Ocean', [
            'bg' => '#eef6f9', 'surface' => '#ffffff', 'surface-2' => '#e3f0f5', 'border' => '#c5dde6',
            'text' => '#0f2a36', 'text-muted' => '#4b6b78', 'primary' => '#0e7490', 'primary-contrast' => '#ffffff',
            'accent' => '#0891b2', 'danger' => '#be123c', 'warning' => '#b45309', 'success' => '#047857',
        ]],
        'forest' => ['Forest', [
            'bg' => '#f1f5f0', 'surface' => '#ffffff', 'surface-2' => '#e6ede4', 'border' => '#cbd8c7',
            'text' => '#1c2b1a', 'text-muted' => '#56684f', 'primary' => '#2f6b3a', 'primary-contrast' => '#ffffff',
            'accent' => '#8a6d3b', 'danger' => '#b91c1c', 'warning' => '#b45309', 'success' => '#15803d',
        ]],
        'sunset' => ['Sunset', [
            'bg' => '#fdf4ef', 'surface' => '#ffffff', 'surface-2' => '#fbe8dd', 'border' => '#f2cdb8',
            'text' => '#3b1d12', 'text-muted' => '#7c4f3d', 'primary' => '#c2410c', 'primary-contrast' => '#ffffff',
            'accent' => '#db2777', 'danger' => '#b91c1c', 'warning' => '#a16207', 'success' => '#15803d',
        ]],
        'high-contrast' => ['High Contrast', [
            'bg' => '#000000', 'surface' => '#000000', 'surface-2' => '#1a1a1a', 'border' => '#ffffff',
            'text' => '#ffffff', 'text-muted' => '#e5e5e5', 'primary' => '#ffff00', 'primary-contrast' => '#000000',
            'accent' => '#00ffff', 'danger' => '#ff6b6b', 'warning' => '#ffd166', 'success' => '#7CFC00',
        ]],
        'solarized' => ['Solarized', [
            'bg' => '#fdf6e3', 'surface' => '#fffbf0', 'surface-2' => '#eee8d5', 'border' => '#d9d2bc',
            'text' => '#073642', 'text-muted' => '#586e75', 'primary' => '#1e6fa8', 'primary-contrast' => '#ffffff',
            'accent' => '#6c71c4', 'danger' => '#dc322f', 'warning' => '#b58900', 'success' => '#859900',
        ]],
        'midnight-purple' => ['Midnight Purple', [
            'bg' => '#13111c', 'surface' => '#1c1928', 'surface-2' => '#262236', 'border' => '#363049',
            'text' => '#ece9f5', 'text-muted' => '#a59fbd', 'primary' => '#a78bfa', 'primary-contrast' => '#13111c',
            'accent' => '#f472b6', 'danger' => '#fb7185', 'warning' => '#fbbf24', 'success' => '#34d399',
        ]],
    ];

    public function run(): void
    {
        // Safe to re-run: refreshes the built-in colours but never touches the admin's default choice.
        foreach (self::THEMES as $slug => [$name, $vars]) {
            $theme = Theme::firstOrNew(['slug' => $slug]);
            $theme->fill([
                'name' => $name,
                'variables' => $vars + ['radius' => Theme::DEFAULT_RADIUS, 'font' => 'system'],
                'is_system' => true,
            ]);

            if (! $theme->exists) {
                $theme->is_default = $slug === 'light' && ! Theme::where('is_default', true)->exists();
            }

            $theme->save();
        }
    }
}
