<?php

namespace App\Models;

use App\Support\Translations;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

/**
 * A link in the portal's header or footer, shown to visitors and customers.
 * Labels are translated under Administration → Languages.
 */
class PortalLink extends Model
{
    public const PLACEMENTS = ['header', 'footer'];

    /** Addresses that may be linked: web, mail, phone, or a path on this site (never javascript: or data:). */
    public const URL_PATTERN = '~^(https?://[^\s<>"]+|mailto:[^\s<>"]+|tel:[0-9+()\s./-]+|/[^\s<>"]*)$~i';

    protected $fillable = ['label', 'url', 'placement', 'position', 'new_tab', 'active'];

    protected $attributes = [
        'placement' => 'footer',
        'position' => 0,
        'new_tab' => false,
        'active' => true,
    ];

    protected function casts(): array
    {
        return ['new_tab' => 'boolean', 'active' => 'boolean', 'position' => 'integer'];
    }

    /**
     * Active links per placement, in order.
     *
     * @return array<string, Collection<int, self>>
     */
    public static function shown(): array
    {
        $links = static::where('active', true)->orderBy('position')->orderBy('id')->get();

        return ['header' => $links->where('placement', 'header')->values(), 'footer' => $links->where('placement', 'footer')->values()];
    }

    /** The label in the current language. */
    public function text(): string
    {
        return (string) app(Translations::class)->content('portal_link', $this->id, 'label', $this->label);
    }
}
