@props(['title', 'count' => null, 'description' => null, 'back' => null, 'backLabel' => null])

@if ($back)
    <p class="admin-record-back"><a class="workspace-button workspace-button-secondary" href="{{ $back }}">{{ $backLabel }}</a></p>
@endif
<header {{ $attributes->class('dashboard-heading') }}>
    <div>
        @isset($titleBadge)
            <div class="dashboard-title-with-badge">
                <h1>{{ $title }}</h1>
                {{ $titleBadge }}
            </div>
        @else
            <h1>{{ $title }}@if ($count !== null) <span class="admin-record-badge" aria-label="{{ $count }} pending">{{ $count }}</span>@endif</h1>
        @endisset
        @if ($description)<p>{{ $description }}</p>@endif
    </div>
    @if ($slot->isNotEmpty())<div class="admin-record-actions">{{ $slot }}</div>@endif
</header>
