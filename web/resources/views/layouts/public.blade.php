<!DOCTYPE html>
<html lang="en">
<head>
    <link rel="icon" href="{{ asset('favicon.ico') }}">
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light">
    <meta name="description" content="AssocMap supports community livelihood association management, project monitoring, and GIS mapping.">
    <title>@yield('title', 'AssocMap · Community Livelihood Monitoring')</title>
    <link rel="stylesheet" href="{{ asset('css/public-landing.css') }}">
    <script src="{{ asset('js/public-navigation.js') }}" defer></script>
</head>
<body class="public-page" id="top">
    <a class="skip-link" href="#public-main">Skip to content</a>
    @include('partials.public-navbar')
    <main id="public-main" class="public-main" tabindex="-1">
        @yield('content')
    </main>
    @include('partials.public-footer')
</body>
</html>
