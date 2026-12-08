@extends('admin.layout')

@section('title', __('admin.nav.themes'))

@section('admin')
    <h1>{{ $theme->exists ? $theme->name : __('admin.themes.new') }}</h1>

    @if ($problems = $theme->contrastProblems())
        <div class="alert alert-error">
            <strong>{{ __('admin.themes.contrast_title') }}</strong>
            <ul class="plain-list small">
                @foreach ($problems as [$fg, $bg, $ratio, $required])
                    <li>{{ __('admin.themes.contrast_line', ['fg' => __('admin.themes.colors.'.$fg), 'bg' => __('admin.themes.colors.'.$bg), 'ratio' => $ratio, 'required' => $required]) }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="theme-editor">
        <form method="POST" class="admin-form" data-theme-form
              action="{{ $theme->exists ? route('admin.themes.update', $theme) : route('admin.themes.store') }}">
            @csrf
            @if ($theme->exists) @method('PUT') @endif

            <section class="card">
                <x-form.input name="name" :label="__('admin.name')" :value="$theme->name" required maxlength="60" />

                <h2>{{ __('admin.themes.colors_title') }}</h2>
                <div class="color-grid">
                    @foreach (\App\Models\Theme::COLORS as $color)
                        <div class="color-field">
                            <input type="color" id="color-{{ $color }}" name="colors[{{ $color }}]" value="{{ old('colors.'.$color, $theme->color($color)) }}" data-theme-var="{{ $color }}">
                            <label for="color-{{ $color }}">{{ __('admin.themes.colors.'.$color) }}</label>
                        </div>
                        @error('colors.'.$color)<div class="error">{{ $message }}</div>@enderror
                    @endforeach
                </div>

                <div class="grid-2">
                    <x-form.input name="radius" type="number" min="0" max="24" :label="__('admin.themes.radius')" :value="$theme->radius()" data-theme-var="radius" data-unit="px" />
                    <x-form.select name="font" :label="__('admin.themes.font')" :value="$theme->font()" data-theme-font
                                   :options="collect(\App\Models\Theme::FONTS)->mapWithKeys(fn ($stack, $key) => [$key => __('admin.themes.fonts.'.$key)])->all()" />
                </div>
            </section>

            <section class="card">
                <x-form.textarea name="custom_css" :label="__('admin.themes.custom_css')" :value="$theme->custom_css" rows="10" class="mono" spellcheck="false"
                                 :hint="__('admin.themes.custom_css_hint')" />
            </section>

            <div class="actions">
                <a class="btn btn-secondary" href="{{ route('admin.themes.index') }}">{{ __('admin.cancel') }}</a>
                <button class="btn" type="submit">{{ __('admin.save') }}</button>
            </div>
        </form>

        <aside class="theme-live" aria-label="{{ __('admin.themes.live_preview') }}">
            <h2>{{ __('admin.themes.live_preview') }}</h2>
            <div class="theme-preview" data-theme-preview
                 @foreach (\App\Models\Theme::FONTS as $key => $stack) data-font-{{ $key }}="{{ $stack }}" @endforeach>
                <div class="card">
                    <h3>{{ __('admin.themes.sample_title') }}</h3>
                    <p>{{ __('admin.themes.sample_text') }} <a href="#" tabindex="-1">{{ __('admin.themes.sample_link') }}</a>.</p>
                    <p class="muted small">{{ __('admin.themes.sample_muted') }}</p>
                    <p>
                        <span class="badge badge-new">{{ __('admin.states.new') }}</span>
                        <span class="badge badge-open">{{ __('admin.states.open') }}</span>
                        <span class="badge badge-paused">{{ __('admin.states.paused') }}</span>
                        <span class="badge badge-deleted">{{ __('admin.states.deleted') }}</span>
                    </p>
                    <input type="text" value="{{ __('admin.themes.sample_input') }}" aria-label="{{ __('admin.themes.sample_input') }}" tabindex="-1">
                    <div class="actions">
                        <button class="btn btn-secondary" type="button" tabindex="-1">{{ __('admin.cancel') }}</button>
                        <button class="btn" type="button" tabindex="-1">{{ __('admin.save') }}</button>
                    </div>
                </div>
                <div class="alert alert-success">{{ __('admin.saved') }}</div>
                <div class="alert alert-error">{{ __('admin.themes.sample_error') }}</div>
            </div>
            <p class="muted small">{{ __('admin.themes.preview_hint') }}</p>
        </aside>
    </div>
@endsection
