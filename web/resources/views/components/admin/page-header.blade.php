@props(['title', 'count' => null, 'description' => null, 'back' => null, 'backLabel' => null])

@if ($back)
    <p class="admin-record-back"><a href="{{ $back }}">{{ $backLabel }}</a></p>
@endif
<header {{ $attributes->class('dashboard-heading') }}>
    <div>
        <h1>{{ $title }}@if ($count !== null) <span class="admin-record-badge" aria-label="{{ $count }} pending">{{ $count }}</span>@endif</h1>
        @if ($description)<p>{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="admin-record-actions">{{ $slot }}</div>@endif
</header>
