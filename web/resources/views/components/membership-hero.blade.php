@props(['title', 'description' => null])

<header class="membership-hero">
    <x-membership-waves />
    <div class="membership-hero-inner">
        <div class="min-w-0">
            <h1>{{ $title }}</h1>
            @if ($description)
                <p class="membership-hero-description">{{ $description }}</p>
            @endif
        </div>
        @if ($slot->isNotEmpty())
            <div class="membership-hero-actions">{{ $slot }}</div>
        @endif
    </div>
</header>
