{{-- Provides the shared layout for public pages. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.pwa-head')
    <meta name="color-scheme" content="light">
    <meta name="description" content="AssocMap supports community livelihood association management, project monitoring, and GIS mapping.">
    <title>@yield('title', 'AssocMap · Community Livelihood Monitoring')</title>
    @vite('resources/css/public.css')
    @if (config('app.env') === 'local')
    <link rel="stylesheet" href="{{ asset('css/local-test-mode.css') }}">
    <script src="{{ asset('js/local-test-mode.js') }}" defer></script>
    @endif
    <script src="{{ asset('js/public-navigation.js') }}" defer></script>
</head>
<body class="public-page" id="top">
    <a class="skip-link" href="#public-main">Skip to content</a>
    @include('partials.public-navbar')
    <main id="public-main" class="public-main" tabindex="-1">
        @yield('content')
    </main>
    @include('partials.public-footer')
    @if (config('app.env') === 'local')
    <aside class="local-test-panel" aria-label="Application test mode">
        <button type="button" class="local-test-move" data-test-move aria-label="Move test mode control" title="Drag to move; use arrow keys to reposition">⠿</button>
        <button type="button" data-test-mode aria-pressed="false"><span class="local-test-dot" aria-hidden="true"></span><span data-test-mode-label>Test mode: Off</span></button>
    </aside>
    @endif
</body>
</html>
