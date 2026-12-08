@extends('admin.layout')

@section('title', __('admin.nav.columns'))

@section('admin')
    <h1>{{ __('admin.nav.columns') }}</h1>
    <p class="muted">{{ __('admin.columns.intro') }}</p>

    <form method="POST" action="{{ route('admin.columns.update') }}" class="card">
        @csrf @method('PUT')
        @php($checked = old('columns', $chosen))
        @error('columns')<div class="error">{{ $message }}</div>@enderror
        @error('columns.*')<div class="error">{{ $message }}</div>@enderror

        <p class="muted small">{{ __('admin.columns.order_hint', ['max' => $maxFields]) }}</p>

        {{-- The order of this list is the order of the columns; app.js moves the items. --}}
        <ol class="order-list" data-order-list aria-label="{{ __('admin.nav.columns') }}">
            @foreach ($order as $key)
                <li class="order-item" data-order-item>
                    <button type="button" class="order-handle" data-order-handle aria-label="{{ __('admin.columns.move', ['column' => $labels[$key]]) }}" title="{{ __('admin.columns.move_hint') }}">⠿</button>
                    @if ($key === 'subject')
                        <input type="hidden" name="columns[]" value="subject">
                        <label class="check"><input type="checkbox" checked disabled> <span>{{ $labels[$key] }} <span class="muted small">· {{ __('admin.columns.always') }}</span></span></label>
                    @else
                        <label class="check">
                            <input type="checkbox" name="columns[]" value="{{ $key }}" @checked(in_array($key, $checked, true))>
                            <span>{{ $labels[$key] }}
                                @if (str_starts_with($key, 'field:'))<span class="muted small">· {{ isset($fieldQueues[$key]) ? __('admin.columns.field_queue', ['queue' => $fieldQueues[$key]]) : __('admin.columns.field') }}</span>@endif
                            </span>
                        </label>
                    @endif
                    <span class="order-buttons">
                        <button type="button" class="btn btn-secondary btn-sm" data-order-up aria-label="{{ __('admin.columns.up', ['column' => $labels[$key]]) }}">↑</button>
                        <button type="button" class="btn btn-secondary btn-sm" data-order-down aria-label="{{ __('admin.columns.down', ['column' => $labels[$key]]) }}">↓</button>
                    </span>
                </li>
            @endforeach
        </ol>

        <div class="actions">
            <a class="btn btn-secondary" href="{{ route('tickets.index') }}">{{ __('admin.columns.preview') }}</a>
            <button class="btn btn-secondary" type="submit" name="reset" value="1">{{ __('admin.columns.reset') }}</button>
            <button class="btn" type="submit">{{ __('admin.columns.save') }}</button>
        </div>
    </form>
@endsection
