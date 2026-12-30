@props(['name', 'label', 'type' => 'text', 'value' => null, 'help' => null])

@php
    $id = $attributes->get('id', $name);
    $invalid = $errors->has($name);
    $value = old($name, $value);
    $descriptions = array_filter([$help ? $id.'-help' : null, $invalid ? $id.'-error' : null]);
    $control = $attributes->merge([
        'id' => $id, 'name' => $name,
        'aria-invalid' => $invalid ? 'true' : null,
        'aria-describedby' => $descriptions ? implode(' ', $descriptions) : null,
    ]);
@endphp

<div class="admin-field">
    <label for="{{ $id }}">{{ $label }} @if ($attributes->has('required')) <span class="project-required" aria-hidden="true">*</span> @endif</label>
    @if ($type === 'select')
        <select {{ $control }}>{{ $slot }}</select>
    @elseif ($type === 'textarea')
        <textarea {{ $control }}>{{ is_scalar($value) ? $value : '' }}</textarea>
    @elseif ($type === 'file')
        <input type="file" {{ $control }}>
    @else
        <input type="{{ $type }}" value="{{ is_scalar($value) ? $value : '' }}" {{ $control }}>
    @endif
    @if ($help)<p class="admin-record-note" id="{{ $id }}-help">{{ $help }}</p>@endif
    @error($name)
        <p class="error" id="{{ $id }}-error">{{ $message }}</p>
    @enderror
</div>
