{{-- Language choice for visitors and customers; staff work in English. Kept on the same page via GET ?lang=. --}}
@inject('translations', 'App\Support\Translations')
@php($locales = $translations->locales())
@if (count($locales) > 1 && ! auth()->user()?->isStaff())
    <form method="GET" action="{{ url()->current() }}" class="lang-menu">
        @foreach (request()->except('lang') as $name => $value)
            @if (is_string($value))<input type="hidden" name="{{ $name }}" value="{{ $value }}">@endif
        @endforeach
        <label class="sr-only" for="lang-menu">{{ __('landing.language') }}</label>
        <select id="lang-menu" name="lang" data-autosubmit>
            @foreach ($locales as $code => $name)
                <option value="{{ $code }}" lang="{{ str_replace('_', '-', $code) }}" @selected(app()->getLocale() === $code)>{{ $name }}</option>
            @endforeach
        </select>
        <noscript><button class="btn btn-secondary btn-sm" type="submit">OK</button></noscript>
    </form>
@endif
