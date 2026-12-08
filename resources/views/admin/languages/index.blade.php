@extends('admin.layout')

@section('title', __('admin.nav.languages'))

@section('admin')
    <h1>{{ __('admin.nav.languages') }}</h1>
    <p class="muted">{{ __('admin.languages.intro') }}</p>

    <div class="table-wrap">
        <table class="admin-table">
            <thead><tr>
                <th>{{ __('admin.languages.language') }}</th><th>{{ __('admin.languages.code') }}</th>
                <th>{{ __('admin.languages.translated') }}</th><th>{{ __('admin.languages.default') }}</th><th></th>
            </tr></thead>
            <tbody>
                @foreach ($locales as $code => $name)
                    <tr>
                        <td>{{ $name }}@if ($code === \App\Support\Translations::SOURCE) <span class="muted small">({{ __('admin.languages.source') }})</span>@endif</td>
                        <td><code>{{ $code }}</code></td>
                        <td>
                            <span class="progress" aria-hidden="true"><span class="progress-bar progress-{{ intdiv($completion[$code], 10) * 10 }}"></span></span>
                            {{ $completion[$code] }} %
                        </td>
                        <td>
                            @if ($code === $default)
                                ✔ {{ __('admin.languages.default') }}
                            @else
                                <form method="POST" action="{{ route('admin.languages.default') }}" class="inline">
                                    @csrf @method('PUT')
                                    <input type="hidden" name="locale" value="{{ $code }}">
                                    <button class="btn-link" type="submit">{{ __('admin.languages.make_default') }}</button>
                                </form>
                            @endif
                        </td>
                        <td class="row-actions">
                            <a href="{{ route('admin.languages.edit', $code) }}">{{ $code === \App\Support\Translations::SOURCE ? __('admin.languages.adjust') : __('admin.languages.translate') }}</a>
                            @unless ($code === \App\Support\Translations::SOURCE)
                                <form method="POST" action="{{ route('admin.languages.destroy', $code) }}" class="inline" data-confirm="{{ __('admin.languages.confirm_remove', ['name' => $name]) }}">
                                    @csrf @method('DELETE')
                                    <button class="btn-link danger" type="submit">{{ __('admin.delete') }}</button>
                                </form>
                            @endunless
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    <form method="POST" action="{{ route('admin.languages.store') }}" class="card">
        @csrf
        <h2>{{ __('admin.languages.add') }}</h2>
        <div class="grid-2">
            <x-form.input name="name" :label="__('admin.languages.name')" placeholder="Français" required maxlength="40" :hint="__('admin.languages.name_hint')" />
            <x-form.input name="code" :label="__('admin.languages.code')" placeholder="fr" required maxlength="10" :hint="__('admin.languages.code_hint')" />
        </div>
        <div class="actions"><button class="btn" type="submit">{{ __('admin.languages.add_button') }}</button></div>
    </form>
@endsection
