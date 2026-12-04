{{-- Include in the head of each shared layout; production pages receive no testing assets. --}}
@if (config('app.env') === 'local')
    <link rel="stylesheet" href="{{ asset('css/development-test-mode.css') }}">
    <script src="{{ asset('js/development-test-mode.js') }}" defer></script>
@endif
