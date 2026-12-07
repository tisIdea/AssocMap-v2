{{-- Include in the head of each shared layout; production pages receive no testing assets. --}}
@if (config('app.env') === 'local')
    <meta name="development-testing-url" content="{{ route('development.testing') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="stylesheet" href="{{ asset('css/development-test-mode.css') }}">
    <script src="{{ asset('js/development-test-mode.js') }}" defer></script>
@endif
