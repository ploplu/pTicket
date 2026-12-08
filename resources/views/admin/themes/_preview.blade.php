{{-- Miniature of the app in a theme's colours. SVG presentation attributes are not inline styles, so the CSP allows them. --}}
@php($c = fn ($name) => $theme->color($name))
@php($r = round($theme->radius() / 2, 1))
<svg class="theme-thumb" viewBox="0 0 160 100" role="img" aria-label="{{ __('admin.themes.preview_of', ['name' => $theme->name]) }}">
    <rect width="160" height="100" fill="{{ $c('bg') }}"/>
    <rect width="160" height="14" fill="{{ $c('surface') }}"/>
    <rect y="14" width="160" height="1" fill="{{ $c('border') }}"/>
    <rect x="6" y="5" width="28" height="4" rx="2" fill="{{ $c('text') }}"/>
    <rect x="0" y="15" width="38" height="85" fill="{{ $c('surface') }}"/>
    <rect x="38" y="15" width="1" height="85" fill="{{ $c('border') }}"/>
    <rect x="4" y="21" width="30" height="7" rx="{{ $r }}" fill="{{ $c('primary') }}"/>
    <rect x="7" y="23.5" width="16" height="2" rx="1" fill="{{ $c('primary-contrast') }}"/>
    <rect x="7" y="33" width="20" height="2" rx="1" fill="{{ $c('text-muted') }}"/>
    <rect x="7" y="40" width="24" height="2" rx="1" fill="{{ $c('text-muted') }}"/>
    <rect x="46" y="22" width="106" height="70" rx="{{ $r }}" fill="{{ $c('surface') }}" stroke="{{ $c('border') }}"/>
    <rect x="53" y="29" width="50" height="4" rx="2" fill="{{ $c('text') }}"/>
    <rect x="53" y="38" width="88" height="2" rx="1" fill="{{ $c('text-muted') }}"/>
    <rect x="53" y="44" width="72" height="2" rx="1" fill="{{ $c('text-muted') }}"/>
    <rect x="53" y="53" width="16" height="5" rx="2.5" fill="{{ $c('success') }}"/>
    <rect x="72" y="53" width="16" height="5" rx="2.5" fill="{{ $c('warning') }}"/>
    <rect x="91" y="53" width="16" height="5" rx="2.5" fill="{{ $c('danger') }}"/>
    <rect x="110" y="53" width="16" height="5" rx="2.5" fill="{{ $c('accent') }}"/>
    <rect x="112" y="76" width="32" height="9" rx="{{ $r }}" fill="{{ $c('primary') }}"/>
    <rect x="118" y="79.5" width="20" height="2" rx="1" fill="{{ $c('primary-contrast') }}"/>
</svg>
