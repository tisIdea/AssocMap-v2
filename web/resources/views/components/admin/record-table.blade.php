@props(['label', 'help' => null])

<div {{ $attributes->class('association-table-wrapper') }} role="region" aria-label="{{ $label }}" @if ($help) aria-describedby="{{ $help }}" @endif tabindex="0">
    <table class="association-table" role="table">
        <caption class="workspace-sr-only">{{ $label }}</caption>
        {{ $slot }}
    </table>
</div>
