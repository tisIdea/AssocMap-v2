@props(['title', 'eyebrow' => null, 'description' => null, 'brand' => null, 'showLogo' => true])

<header @class(['membership-hero', 'membership-hero-stacked' => $brand])>
    <x-membership-waves />
    <div class="membership-hero-inner">
        @if ($brand)
            <div class="membership-brand-row">
                @if ($showLogo)
                    <a class="membership-brand" href="{{ route('home') }}">
                        <span class="membership-brand-icon"><x-assocmap-mark /></span>
                        <span><strong>AssocMap</strong><small>{{ $brand }}</small></span>
                    </a>
                @else
                    <span class="membership-brand-label">{{ $brand }}</span>
                @endif
                @if ($slot->isNotEmpty())<div class="membership-hero-actions">{{ $slot }}</div>@endif
            </div>
        @endif
        <div class="membership-hero-title">
            @if ($eyebrow)
                <div class="membership-hero-meta">
                    <p class="membership-eyebrow">{{ $eyebrow }}</p>
                </div>
            @endif
            <div @class(['flex flex-wrap items-center gap-x-3 gap-y-1' => isset($status)])>
                <h1 class="min-w-0">{{ $title }}</h1>
                {{ $status ?? '' }}
            </div>
            @if (isset($summary))
                <p class="membership-hero-description">{{ $summary }}</p>
            @elseif ($description)
                <p class="membership-hero-description">{{ $description }}</p>
            @endif
        </div>
        @if (! $brand && $slot->isNotEmpty())<div class="membership-hero-actions">{{ $slot }}</div>@endif
    </div>
</header>
