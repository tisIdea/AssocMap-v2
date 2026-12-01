@props(['name', 'label', 'type' => 'text'])

@php
    $invalid = $errors->has($name);
    $value = old($name);
    $control = $attributes->merge([
        'id' => $name, 'name' => $name,
        'aria-invalid' => $invalid ? 'true' : null,
        'aria-describedby' => $invalid ? $name.'-error' : null,
    ]);
@endphp

<div class="admin-field">
    <label for="{{ $name }}">{{ $label }} @if ($attributes->has('required')) <small>Required</small> @endif</label>
    @if ($type === 'select')
        <select {{ $control }}>{{ $slot }}</select>
    @elseif ($type === 'textarea')
        <textarea {{ $control }}>{{ is_scalar($value) ? $value : '' }}</textarea>
    @elseif ($type === 'file')
        <input type="file" {{ $control }}>
    @else
        <input type="{{ $type }}" value="{{ is_scalar($value) ? $value : '' }}" {{ $control }}>
    @endif
    @error($name)
        <p class="error" id="{{ $name }}-error">{{ $message }}</p>
    @enderror
</div>
