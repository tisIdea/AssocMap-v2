{{-- Provides the shared layout for staff pages. --}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    @include('partials.pwa-head')
    @include('partials.development-test-assets')
    <title>@yield('title') — AssocMap</title>
    @vite('resources/css/admin.css')
    <link rel="stylesheet" href="{{ asset('css/layout.css') }}">
    @stack('styles')
</head>
<body class="@yield('body-class')">
    <main class="@yield('main-class')">
        @yield('content')
    </main>
    @include('partials.development-test-control')
</body>
</html>
