@props(['title', 'description' => null, 'back' => null, 'backLabel' => null])

@if ($back)
    <p class="admin-record-back"><a href="{{ $back }}">{{ $backLabel }}</a></p>
@endif
<header {{ $attributes->class('dashboard-heading') }}>
    <div>
        <h1>{{ $title }}</h1>
        @if ($description)<p>{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="admin-record-actions">{{ $slot }}</div>@endif
</header>
