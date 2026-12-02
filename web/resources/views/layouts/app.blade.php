<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#145A7D">
    <link rel="manifest" href="{{ asset('manifest.webmanifest') }}">
    <link rel="apple-touch-icon" href="{{ asset('images/branding/icon-192.png') }}">
    <title>@yield('title') — AssocMap</title>
    @vite('resources/css/layout.css')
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
    @stack('scripts')
</body>
</html>
