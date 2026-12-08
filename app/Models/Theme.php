<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * A colour theme: values for the CSS custom properties of public/css/app.css
 * plus optional custom CSS (already sanitised by App\Support\ThemeCss).
 */
class Theme extends Model
{
    /** Colour variables every theme defines, in display order. */
    public const COLORS = [
        'bg', 'surface', 'surface-2', 'border', 'text', 'text-muted',
        'primary', 'primary-contrast', 'accent', 'danger', 'warning', 'success',
    ];

    /** Local font stacks only: the CSP does not allow web fonts from elsewhere. */
    public const FONTS = [
        'system' => 'system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif',
        'humanist' => 'Seravek, "Gill Sans Nova", Ubuntu, Calibri, "DejaVu Sans", source-sans-pro, sans-serif',
        'serif' => 'Charter, "Bitstream Charter", "Sitka Text", Cambria, Georgia, serif',
        'rounded' => 'ui-rounded, "Hiragino Maru Gothic ProN", Quicksand, Comfortaa, Manjari, "Arial Rounded MT", "Arial Rounded MT Bold", Calibri, source-sans-pro, sans-serif',
        'mono' => 'ui-monospace, "Cascadia Code", "Source Code Pro", Menlo, Consolas, "DejaVu Sans Mono", monospace',
    ];

    public const DEFAULT_RADIUS = 8;

    protected $fillable = ['name', 'slug', 'variables', 'custom_css', 'is_default', 'is_system'];

    protected function casts(): array
    {
        return [
            'variables' => 'array',
            'is_default' => 'boolean',
            'is_system' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        // The compiled stylesheet is kept in `css` for backups and quick serving.
        static::saving(fn (self $theme) => $theme->css = $theme->stylesheet());
    }

    public static function default(): ?self
    {
        return static::where('is_default', true)->first() ?? static::orderBy('id')->first();
    }

    public function users(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(User::class);
    }

    public function color(string $name): string
    {
        $value = (string) (($this->variables ?? [])[$name] ?? '');

        return preg_match('/^#[0-9a-f]{6}$/i', $value) ? strtolower($value) : '#808080';
    }

    public function radius(): int
    {
        $radius = (int) preg_replace('/\D/', '', (string) (($this->variables ?? [])['radius'] ?? self::DEFAULT_RADIUS));

        return max(0, min(24, $radius));
    }

    public function font(): string
    {
        $font = (string) (($this->variables ?? [])['font'] ?? 'system');

        return array_key_exists($font, self::FONTS) ? $font : 'system';
    }

    /**
     * Dark backgrounds also switch native controls (scrollbars, date pickers) to dark.
     */
    public function isDark(): bool
    {
        return self::luminance($this->color('bg')) < 0.4;
    }

    public function stylesheet(): string
    {
        $lines = array_map(fn ($name) => "  --{$name}: {$this->color($name)};", self::COLORS);
        $lines[] = '  --radius: '.$this->radius().'px;';
        $lines[] = '  --font: '.self::FONTS[$this->font()].';';
        $lines[] = '  color-scheme: '.($this->isDark() ? 'dark' : 'light').';';

        $css = ":root {\n".implode("\n", $lines)."\n}\n";

        return $this->custom_css ? $css."\n/* Custom CSS */\n".$this->custom_css."\n" : $css;
    }

    /**
     * Colour pairs below the WCAG AA contrast ratio.
     *
     * @return list<array{0: string, 1: string, 2: float, 3: float}> foreground, background, ratio, required
     */
    public function contrastProblems(): array
    {
        $pairs = [
            ['text', 'bg', 4.5], ['text', 'surface', 4.5], ['text-muted', 'surface', 4.5],
            ['primary-contrast', 'primary', 4.5], ['primary', 'surface', 3.0],
            ['danger', 'surface', 3.0], ['success', 'surface', 3.0], ['warning', 'surface', 3.0],
        ];

        $problems = [];
        foreach ($pairs as [$fg, $bg, $required]) {
            $ratio = self::contrast($this->color($fg), $this->color($bg));
            if ($ratio < $required) {
                $problems[] = [$fg, $bg, round($ratio, 2), $required];
            }
        }

        return $problems;
    }

    public static function contrast(string $a, string $b): float
    {
        [$light, $dark] = [max(self::luminance($a), self::luminance($b)), min(self::luminance($a), self::luminance($b))];

        return ($light + 0.05) / ($dark + 0.05);
    }

    /**
     * WCAG relative luminance of a #rrggbb colour.
     */
    public static function luminance(string $hex): float
    {
        $channels = array_map(function ($i) use ($hex) {
            $c = hexdec(substr($hex, $i, 2)) / 255;

            return $c <= 0.03928 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, [1, 3, 5]);

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}
