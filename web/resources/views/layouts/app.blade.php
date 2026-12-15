<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    @include('partials.pwa-head')
    <title>@yield('title') — AssocMap</title>
    @vite('resources/css/layout.css')
    @include('partials.development-test-assets')
    @stack('styles')
</head>
<body class="@yield('body-class')" data-service-worker-url="{{ url('sw.js') }}">
    @hasSection('workspace')
        @yield('workspace')
    @else
        <main class="@yield('main-class')">
            @yield('content')
        </main>
    @endif
    @vite('resources/js/pwa.js')
    @include('partials.development-test-control')
    @stack('scripts')
</body>
</html>
