<?php

namespace App\Support;

use GdImage;
use Illuminate\Support\Facades\Storage;

/**
 * Square PNG icons for the installable web app (home screen, app switcher),
 * made from the uploaded logo, or a drawing of the built-in logo when none is
 * uploaded. Cached on the local disk; the cache key carries the logo version
 * and background colour, so a new logo or theme gives new files.
 */
class AppIcon
{
    public const SIZES = [180, 192, 512];

    /** Browser tab icons: the logo on a transparent square, as large as it fits. */
    public const FAVICON_SIZES = [32, 48, 192];

    private const DIR = 'app-icons';

    /** Drawn 4x larger, then scaled down: GD has no anti-aliasing for thick lines. */
    private const SUPERSAMPLE = 4;

    public function __construct(private readonly Branding $branding, private readonly Settings $settings) {}

    /**
     * Changes whenever the icon would look different; used in icon URLs.
     */
    public function version(): string
    {
        return $this->settings->get('logo_version', 0).'-'.ltrim($this->background(), '#');
    }

    /** Top bar colour of the public theme, so the icon matches the app. */
    public function background(): string
    {
        return $this->branding->theme(null)?->color('surface') ?? '#ffffff';
    }

    /**
     * Path of the cached PNG on the local disk, generated on first use.
     */
    public function path(int $size, bool $maskable = false, bool $favicon = false): string
    {
        $key = $this->version();
        $path = self::DIR.'/'.$key.'-'.$size.($maskable ? '-maskable' : '').($favicon ? '-favicon' : '').'.png';
        $disk = Storage::disk('local');

        if (! $disk->exists($path)) {
            // Drop icons of an older logo or theme.
            foreach ($disk->files(self::DIR) as $old) {
                if (! str_starts_with(basename($old), $key.'-')) {
                    $disk->delete($old);
                }
            }
            $disk->put($path, $favicon ? $this->renderFavicon($size) : $this->render($size, $maskable));
        }

        return $path;
    }

    /**
     * The logo scaled into a transparent square, centred: tab icons sit on the
     * browser's own bar colour, so no background and hardly any margin.
     */
    public function renderFavicon(int $size): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 0, 0, 0, 127));

        $logo = $this->trim($this->logoImage($size));
        $w = imagesx($logo);
        $h = imagesy($logo);
        $scale = min($size / $w, $size / $h);
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));

        // Without blending the logo's own transparency is copied as it is.
        imagecopyresampled($canvas, $logo, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $w, $h);

        ob_start();
        imagepng($canvas, null, 9);

        return (string) ob_get_clean();
    }

    /**
     * Cuts away transparent or white margins around the logo, so the small
     * icon shows the logo itself rather than its padding.
     */
    private function trim(GdImage $image): GdImage
    {
        $w = imagesx($image);
        $h = imagesy($image);
        $empty = function (int $x, int $y) use ($image): bool {
            $rgba = imagecolorat($image, $x, $y);
            $alpha = ($rgba >> 24) & 0x7f;
            $r = ($rgba >> 16) & 0xff;
            $g = ($rgba >> 8) & 0xff;
            $b = $rgba & 0xff;

            return $alpha > 120 || ($r > 245 && $g > 245 && $b > 245);
        };

        [$top, $bottom, $left, $right] = [0, $h - 1, 0, $w - 1];
        $rowEmpty = function (int $y) use ($w, $empty): bool { for ($x = 0; $x < $w; $x++) { if (! $empty($x, $y)) { return false; } } return true; };
        $colEmpty = function (int $x, int $top, int $bottom) use ($empty): bool { for ($y = $top; $y <= $bottom; $y++) { if (! $empty($x, $y)) { return false; } } return true; };

        while ($top < $bottom && $rowEmpty($top)) {
            $top++;
        }
        while ($bottom > $top && $rowEmpty($bottom)) {
            $bottom--;
        }
        while ($left < $right && $colEmpty($left, $top, $bottom)) {
            $left++;
        }
        while ($right > $left && $colEmpty($right, $top, $bottom)) {
            $right--;
        }

        if ($top === 0 && $left === 0 && $bottom === $h - 1 && $right === $w - 1) {
            return $image;
        }

        $cropped = imagecrop($image, ['x' => $left, 'y' => $top, 'width' => $right - $left + 1, 'height' => $bottom - $top + 1]);

        return $cropped instanceof GdImage ? $cropped : $image;
    }

    /**
     * Maskable icons are cropped to a circle or squircle by Android, so the
     * logo must stay inside the middle 80 %; plain icons can use more room.
     */
    public function render(int $size, bool $maskable = false): string
    {
        $canvas = imagecreatetruecolor($size, $size);
        [$r, $g, $b] = $this->rgb($this->background());
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, $r, $g, $b));

        $box = (int) round($size * ($maskable ? 0.6 : 0.8));
        $logo = $this->logoImage($box);
        $w = imagesx($logo);
        $h = imagesy($logo);
        $scale = min($box / $w, $box / $h);
        $dw = max(1, (int) round($w * $scale));
        $dh = max(1, (int) round($h * $scale));

        imagealphablending($canvas, true);
        imagecopyresampled($canvas, $logo, intdiv($size - $dw, 2), intdiv($size - $dh, 2), 0, 0, $dw, $dh, $w, $h);

        ob_start();
        imagepng($canvas, null, 9);

        return (string) ob_get_clean();
    }

    private function logoImage(int $box): GdImage
    {
        if ($path = $this->branding->logoPath()) {
            $image = @imagecreatefromstring((string) Storage::disk('local')->get($path));
            if ($image instanceof GdImage) {
                return $image;
            }
        }

        return $this->defaultLogo($box);
    }

    /**
     * public/images/logo.svg redrawn with GD (GD can't read SVG): a blue
     * ticket with notches on both sides and a white check mark.
     */
    private function defaultLogo(int $box): GdImage
    {
        $s = $box * self::SUPERSAMPLE / 64; // the SVG is 64 units wide
        $n = (int) round(64 * $s);
        $img = imagecreatetruecolor($n, $n);
        imagesavealpha($img, true);
        imagealphablending($img, false);
        imagefill($img, 0, 0, imagecolorallocatealpha($img, 0, 0, 0, 127));
        imagealphablending($img, true);

        $blue = imagecolorallocate($img, 0x25, 0x63, 0xeb);
        $white = imagecolorallocate($img, 255, 255, 255);
        $hole = imagecolorallocatealpha($img, 0, 0, 0, 127);

        // Rounded rectangle x=4 y=14 w=56 h=36 rx=6.
        [$x1, $y1, $x2, $y2, $rx] = [4 * $s, 14 * $s, 60 * $s, 50 * $s, 6 * $s];
        imagefilledrectangle($img, (int) ($x1 + $rx), (int) $y1, (int) ($x2 - $rx), (int) $y2, $blue);
        imagefilledrectangle($img, (int) $x1, (int) ($y1 + $rx), (int) $x2, (int) ($y2 - $rx), $blue);
        foreach ([[$x1 + $rx, $y1 + $rx], [$x2 - $rx, $y1 + $rx], [$x1 + $rx, $y2 - $rx], [$x2 - $rx, $y2 - $rx]] as [$cx, $cy]) {
            imagefilledellipse($img, (int) $cx, (int) $cy, (int) (2 * $rx), (int) (2 * $rx), $blue);
        }

        // Notches: cut out (transparent) so they take the icon background.
        imagealphablending($img, false);
        imagefilledellipse($img, (int) (4 * $s), (int) (32 * $s), (int) (12 * $s), (int) (12 * $s), $hole);
        imagefilledellipse($img, (int) (60 * $s), (int) (32 * $s), (int) (12 * $s), (int) (12 * $s), $hole);
        imagealphablending($img, true);

        // Check mark M22 32 l7 7 13-14, stroke 5, round caps and joins.
        $points = [[22, 32], [29, 39], [42, 25]];
        $stroke = 5 * $s;
        for ($i = 0; $i < count($points) - 1; $i++) {
            // Each segment as a filled quad: GD's own thick lines are ragged on diagonals.
            [$ax, $ay, $bx, $by] = [$points[$i][0] * $s, $points[$i][1] * $s, $points[$i + 1][0] * $s, $points[$i + 1][1] * $s];
            $len = hypot($bx - $ax, $by - $ay);
            $ox = -($by - $ay) / $len * $stroke / 2;
            $oy = ($bx - $ax) / $len * $stroke / 2;
            imagefilledpolygon($img, array_map('intval', [$ax + $ox, $ay + $oy, $bx + $ox, $by + $oy, $bx - $ox, $by - $oy, $ax - $ox, $ay - $oy]), $white);
        }
        foreach ($points as [$px, $py]) {
            imagefilledellipse($img, (int) ($px * $s), (int) ($py * $s), (int) $stroke, (int) $stroke, $white);
        }

        // Crop to the drawn area (y 14..50) so the logo is centred by its real shape.
        $cropped = imagecrop($img, ['x' => 0, 'y' => (int) (14 * $s), 'width' => $n, 'height' => (int) (36 * $s)]);
        $small = imagecreatetruecolor(intdiv($n, self::SUPERSAMPLE), intdiv(imagesy($cropped), self::SUPERSAMPLE));
        imagealphablending($small, false);
        imagesavealpha($small, true);
        imagecopyresampled($small, $cropped, 0, 0, 0, 0, imagesx($small), imagesy($small), imagesx($cropped), imagesy($cropped));

        return $small;
    }

    /** @return array{int, int, int} */
    private function rgb(string $hex): array
    {
        $hex = ltrim($hex, '#');

        return [hexdec(substr($hex, 0, 2)), hexdec(substr($hex, 2, 2)), hexdec(substr($hex, 4, 2))];
    }
}
