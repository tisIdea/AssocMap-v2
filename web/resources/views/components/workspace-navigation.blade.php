@props(['groups', 'currentRoute', 'routeParameters' => [], 'showBadges' => false])

@foreach ($groups as $group => $links)
    @php
        $isActive = fn ($link) => Str::is((array) ($link[3] ?? $link[2]), $currentRoute);
    @endphp
    @if ($group !== '')
        <details class="workspace-nav-group" open>
            <summary class="workspace-nav-label">{{ $group }}</summary>
    @endif
        @foreach ($links as $link)
            <a class="workspace-nav-link" href="{{ route($link[2], $routeParameters[$link[2]] ?? []) }}" aria-label="{{ $link[0] }}" title="{{ $link[0] }}"
                @if ($isActive($link)) aria-current="page" @endif>
                <x-icon :name="$link[1]" class="workspace-icon" width="20" height="20" />
                <span class="workspace-nav-text">{{ $link[0] }}</span>
                @if ($showBadges && isset($link[4]))
                    <span class="workspace-nav-badge" data-nav-badge="{{ $link[4] }}" aria-hidden="true" hidden></span>
                @endif
            </a>
        @endforeach
    @if ($group !== '')
        </details>
    @endif
@endforeach
