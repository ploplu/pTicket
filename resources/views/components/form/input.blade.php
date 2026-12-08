@props(['name', 'label', 'value' => null, 'type' => 'text', 'hint' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
@endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    <input type="{{ $type }}" id="{{ $id }}" name="{{ $name }}"
           @if (! in_array($type, ['password', 'file'], true)) value="{{ old($key, $value) }}" @endif
           {{ $attributes->except('id') }}
           @error($key) aria-invalid="true" @enderror>
    @if ($hint)<div class="hint">{{ $hint }}</div>@endif
    @error($key)<div class="error">{{ $message }}</div>@enderror
</div>
