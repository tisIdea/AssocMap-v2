<a href="{{ route('public.application.tracking') }}" class="public-nav-tracking"
    @if (request()->routeIs('public.application.form')) data-change-association @endif
    @if (request()->routeIs('public.application.tracking')) aria-current="page" @endif>
    <x-icon name="magnifying-glass" stroke-width="1.5" />
    Track your application
</a>
