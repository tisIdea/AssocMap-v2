@extends('layouts.app')

@section('body-class', 'activation-page')

@section('workspace')
    <header class="activation-header">
        <a class="activation-brand" href="{{ route('home') }}">
            <span class="activation-brand-icon"><x-assocmap-logo alt="" /></span>
            <span><strong>AssocMap</strong><span>BFAR Region VII</span></span>
        </a>
    </header>
    <main class="activation-main">
        <section class="activation-card" aria-labelledby="activation-title">
            <div class="activation-card-header">
                <span class="activation-emblem" aria-hidden="true"><x-workspace-icon name="members" /></span>
                <h1 id="activation-title">@yield('title')</h1>
                <p>@yield('description')</p>
            </div>
            <div class="activation-body">
                @if (session('status'))
                    <p class="activation-feedback" role="status">{{ session('status') }}</p>
                @endif
                @if ($errors->any())
                    <ul class="activation-feedback activation-feedback-error" role="alert">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                @endif
                @yield('content')
            </div>
            <footer class="activation-footer">
                @yield('activation-links')
                @if ($actor ?? null)
                    <a href="{{ route('member.index') }}"><x-icon name="back" /> My memberships</a>
                @else
                    <a href="{{ route('account.login') }}"><x-icon name="back" /> Back to sign in</a>
                @endif
            </footer>
        </section>
    </main>
@endsection
