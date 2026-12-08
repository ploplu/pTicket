@props(['name', 'label', 'options' => [], 'value' => null, 'placeholder' => null, 'hint' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
    $current = (string) old($key, $value instanceof \BackedEnum ? $value->value : $value);
@endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    <select id="{{ $id }}" name="{{ $name }}" {{ $attributes->except('id') }} @error($key) aria-invalid="true" @enderror>
        @if ($placeholder !== null)
            <option value="">{{ $placeholder }}</option>
        @endif
        @foreach ($options as $optionValue => $optionLabel)
            <option value="{{ $optionValue }}" @selected($current === (string) $optionValue)>{{ $optionLabel }}</option>
        @endforeach
    </select>
    @if ($hint)<div class="hint">{{ $hint }}</div>@endif
    @error($key)<div class="error">{{ $message }}</div>@enderror
</div>
