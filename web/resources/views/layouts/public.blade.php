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
    @include('partials.development-test-assets')
    @if (config('app.env') === 'local')
        <script src="{{ asset('js/development-application-preview.js') }}" defer></script>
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
    @include('partials.development-test-control')
</body>
</html>
