<?php

namespace App\Support\Mfa;

use App\Models\User;
use App\Support\Branding;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Support\Facades\Cache;
use PragmaRX\Google2FA\Google2FA;

/**
 * Time-based one-time passwords (RFC 6238) for authenticator apps.
 */
class Totp
{
    public function __construct(
        private readonly Google2FA $google2fa,
        private readonly Branding $branding,
    ) {}

    public function generateSecret(): string
    {
        return $this->google2fa->generateSecretKey(32);
    }

    public function qrCodeSvg(User $user, string $secret): string
    {
        $uri = $this->google2fa->getQRCodeUrl($this->branding->name(), $user->email, $secret);
        $writer = new Writer(new ImageRenderer(new RendererStyle(200, 1), new SvgImageBackEnd));

        // Drop the XML prolog so the SVG can be embedded inline.
        return trim(preg_replace('/^<\?xml.*?\?>/', '', $writer->writeString($uri)));
    }

    /**
     * Accepts the current code (±1 step for clock drift) and refuses to accept
     * the same or an older code twice for this user.
     */
    public function verify(User $user, string $secret, string $code): bool
    {
        $code = preg_replace('/\s+/', '', $code);

        if (! preg_match('/^\d{6}$/', $code)) {
            return false;
        }

        $key = "mfa.totp.last.{$user->id}";
        // A non-null old timestamp makes the library return the matched time step.
        $timestamp = $this->google2fa->verifyKeyNewer($secret, $code, Cache::get($key, 0), 1);

        if ($timestamp === false) {
            return false;
        }

        Cache::put($key, $timestamp, now()->addMinutes(5));

        return true;
    }
}
