@extends('admin.layout')

@section('title', __('admin.nav.numbers'))

@php
    use App\Support\TicketNumbers;
    $previewDate = $today;
    $period = fn ($f) => match (strlen(TicketNumbers::period($f, $previewDate))) { 8 => 'day', 6 => 'month', 4 => 'year', default => 'never' };
@endphp

@section('admin')
    <h1>{{ __('admin.nav.numbers') }}</h1>
    <p class="muted">{{ __('admin.numbers.intro') }}</p>

    <form method="POST" action="{{ route('admin.numbers.update') }}" class="card"
          @if ($ticketCount) data-confirm="{{ __('admin.numbers.confirm', ['count' => $ticketCount]) }}" @endif>
        @csrf @method('PUT')

        <div class="field">
            <label for="number-format">{{ __('admin.numbers.format') }}</label>
            <input type="text" id="number-format" name="format" value="{{ old('format', $format) }}" maxlength="100" required
                   autocomplete="off" spellcheck="false" class="mono" @error('format') aria-invalid="true" @enderror>
            <div class="hint">{{ __('admin.numbers.format_hint') }}</div>
            @error('format')<div class="error">{{ $message }}</div>@enderror
        </div>

        <div class="number-pieces" role="group" aria-label="{{ __('admin.numbers.pieces') }}">
            <span class="small muted">{{ __('admin.numbers.pieces') }}:</span>
            @foreach (__('admin.numbers.tokens') as $token => $label)
                <button type="button" class="btn btn-secondary btn-sm" data-insert="{{ $token }}" data-insert-target="number-format">{{ $label }} <span class="muted">{{ TicketNumbers::TOKENS[$token] }}</span></button>
            @endforeach
            <span class="small muted">{{ __('admin.numbers.characters') }}:</span>
            @foreach (['-', '.', '_', '/'] as $char)
                <button type="button" class="btn btn-secondary btn-sm mono" data-insert="{{ $char }}" data-insert-target="number-format">{{ $char }}</button>
            @endforeach
        </div>

        <x-form.input name="digits" type="number" :label="__('admin.numbers.digits')" :value="$digits" min="1" max="10" required :hint="__('admin.numbers.digits_hint')" />

        {{-- Updated live by app.js while typing. --}}
        <div class="number-preview" data-number-preview data-format-input="number-format" data-digits-input="f-digits"
             data-year="{{ $today->format('Y') }}" data-yy="{{ $today->format('y') }}" data-month="{{ $today->format('m') }}" data-day="{{ $today->format('d') }}"
             data-reset-day="{{ __('admin.numbers.resets.day') }}" data-reset-month="{{ __('admin.numbers.resets.month') }}"
             data-reset-year="{{ __('admin.numbers.resets.year') }}" data-reset-never="{{ __('admin.numbers.resets.never') }}">
            <span class="small muted">{{ __('admin.numbers.preview') }}</span>
            <strong class="mono" data-preview-number>{{ TicketNumbers::render($format, $digits, $today, 1) }}</strong>
            <span class="small muted" data-preview-reset>{{ __('admin.numbers.resets.'.$period($format)) }}</span>
        </div>

        @if ($ticketCount)
            <p class="alert alert-warning">{{ __('admin.numbers.warning', ['count' => $ticketCount]) }}</p>
        @endif

        <div class="actions"><button class="btn" type="submit">{{ __('admin.numbers.save') }}</button></div>
    </form>
@endsection
