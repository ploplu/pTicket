@props(['name', 'label', 'value' => null, 'rows' => 4, 'hint' => null])
@php
    $key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.');
    $id = $attributes->get('id', 'f-'.str_replace('.', '-', $key));
@endphp
<div class="field">
    <label for="{{ $id }}">{{ $label }}</label>
    <textarea id="{{ $id }}" name="{{ $name }}" rows="{{ $rows }}" {{ $attributes->except('id') }} @error($key) aria-invalid="true" @enderror>{{ old($key, $value) }}</textarea>
    @if ($hint)<div class="hint">{{ $hint }}</div>@endif
    @error($key)<div class="error">{{ $message }}</div>@enderror
</div>
