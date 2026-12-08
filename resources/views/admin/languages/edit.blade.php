@extends('admin.layout')

@section('title', __('admin.languages.edit_title', ['name' => $name]))

@section('admin')
    <h1>{{ __('admin.languages.edit_title', ['name' => $name]) }}</h1>
    <p class="muted">
        {{ $locale === \App\Support\Translations::SOURCE ? __('admin.languages.edit_intro_source') : __('admin.languages.edit_intro') }}
        <a href="{{ route('home') }}?lang={{ $locale }}" target="_blank" rel="noopener">{{ __('admin.languages.preview') }}</a>
    </p>

    @unless ($locale === \App\Support\Translations::SOURCE)
        <form method="POST" action="{{ route('admin.languages.rename', $locale) }}" class="card">
            @csrf @method('PATCH')
            <h2>{{ __('admin.languages.settings') }}</h2>
            <div class="grid-2">
                <x-form.input name="name" :label="__('admin.languages.name')" :value="$name" required maxlength="40" />
                <x-form.input name="code" :label="__('admin.languages.code')" :value="$locale" required maxlength="10" :hint="__('admin.languages.code_change_hint')" />
            </div>
            <div class="actions"><button class="btn btn-secondary" type="submit">{{ __('admin.save') }}</button></div>
        </form>
    @endunless

    <nav class="admin-nav" aria-label="{{ __('admin.languages.sections') }}">
        @foreach (array_keys($sections) as $group)
            <a href="#{{ $group }}">{{ __('admin.languages.groups.'.$group) }}
                <span class="muted">({{ count(array_intersect_key($values[$group], $sections[$group])) }}/{{ count($sections[$group]) }})</span></a>
        @endforeach
    </nav>

    @foreach ($sections as $group => $source)
        <form method="POST" action="{{ route('admin.languages.update', [$locale, $group]) }}" class="card translation-group" id="{{ $group }}">
            @csrf @method('PUT')
            <h2>{{ __('admin.languages.groups.'.$group) }}</h2>
            @if ($group === \App\Support\Translations::CONTENT)
                <p class="muted small">{{ __('admin.languages.content_hint') }}</p>
            @endif

            @forelse ($source as $key => $original)
                @php($field = 't['.str_replace('.', '~', $key).']')
                @php($id = 'tr-'.$group.'-'.str_replace(['.', '_'], '-', $key))
                @php($value = old('t.'.str_replace('.', '~', $key), $values[$group][$key] ?? ''))
                <div @class(['translation-row', 'is-missing' => $value === '' && $locale !== \App\Support\Translations::SOURCE])>
                    <label for="{{ $id }}">
                        <span class="translation-key">{{ $labels[$key] ?? $key }}</span>
                        <span class="translation-source">{{ $original }}</span>
                    </label>
                    @if (mb_strlen($original) > 70 || str_contains($original, "\n"))
                        <textarea id="{{ $id }}" name="{{ $field }}" rows="3">{{ $value }}</textarea>
                    @else
                        <input type="text" id="{{ $id }}" name="{{ $field }}" value="{{ $value }}">
                    @endif
                    @error('t.'.$key)<div class="error">{{ $message }}</div>@enderror
                </div>
            @empty
                <p class="muted">{{ __('admin.languages.content_none') }}</p>
            @endforelse

            @if ($source)
                <div class="actions"><button class="btn" type="submit">{{ __('admin.save') }}</button></div>
            @endif
        </form>
    @endforeach
@endsection
