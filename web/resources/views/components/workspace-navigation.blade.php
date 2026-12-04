@props(['groups', 'currentRoute'])

@foreach ($groups as $group => $links)
    @php
        $isActive = fn ($link) => Str::is((array) ($link[3] ?? $link[2]), $currentRoute);
    @endphp
    <details class="workspace-nav-group" open>
        <summary class="workspace-nav-label">{{ $group }}</summary>
        @foreach ($links as $link)
            <a class="workspace-nav-link" href="{{ route($link[2]) }}" aria-label="{{ $link[0] }}" title="{{ $link[0] }}"
                @if ($isActive($link)) aria-current="page" @endif>
                <x-icon :name="$link[1]" class="workspace-icon" width="20" height="20" />
                <span class="workspace-nav-text">{{ $link[0] }}</span>
            </a>
        @endforeach
    </details>
@endforeach
