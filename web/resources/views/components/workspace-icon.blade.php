@props(['name'])

<svg {{ $attributes->class('workspace-icon') }} width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
    @switch($name)
        @case('overview')
            <rect x="3" y="3" width="7" height="7" rx="1"/><rect x="14" y="3" width="7" height="7" rx="1"/><rect x="3" y="14" width="7" height="7" rx="1"/><rect x="14" y="14" width="7" height="7" rx="1"/>
            @break
        @case('association')
            <path d="M4 21V6h10v15M14 11h6v10M2 21h20M8 21v-4h2v4M8 9h2M8 13h2M17 14h1M17 17h1"/>
            @break
        @case('area')
            <path d="M19 10c0 5-7 11-7 11S5 15 5 10a7 7 0 1 1 14 0Z"/><circle cx="12" cy="10" r="2.5"/>
            @break
        @case('project')
            <rect x="5" y="5" width="14" height="16" rx="2"/><path d="M9 5V3h6v2M9 11h6m-6 4h6"/>
            @break
        @case('members')
            <circle cx="9" cy="8" r="3"/><path d="M3 21v-2a6 6 0 0 1 12 0v2M16 5a3 3 0 0 1 0 6M21 21v-2a6 6 0 0 0-4-5"/>
            @break
        @case('officer')
            <path d="m12 3 8 3v6c0 4-3 7-8 9-5-2-8-5-8-9V6zM8 12l3 3 5-6"/>
            @break
        @case('plus')
            <path d="M12 5v14M5 12h14"/>
            @break
        @case('download')
            <path d="M12 3v12m-5-5 5 5 5-5M4 16v5h16v-5"/>
            @break
        @case('sign-out')
            <path d="M9 4H4v16h5M9 12h12m-4-4 4 4-4 4"/>
            @break
        @case('menu')
            <path d="M4 6h16M4 12h16M4 18h16"/>
            @break
        @default
            <path d="M5 12h14m-5-5 5 5-5 5"/>
    @endswitch
</svg>
