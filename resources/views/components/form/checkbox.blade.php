@props(['name', 'label', 'checked' => false, 'hint' => null])
@php($key = trim(str_replace(['[]', '[', ']'], ['', '.', ''], $name), '.'))
<input type="hidden" name="{{ $name }}" value="0">
<label class="check">
    <input type="checkbox" name="{{ $name }}" value="1" @checked(old($key, $checked)) {{ $attributes }}>
    <span>{{ $label }}@if ($hint)<br><span class="muted small">{{ $hint }}</span>@endif</span>
</label>
@error($key)<div class="error">{{ $message }}</div>@enderror
