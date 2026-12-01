@extends('layouts.app')

@section('body-class', 'workspace-page')

@push('styles')
    @vite('resources/css/workspace.css')
@endpush

@push('scripts')
    @vite('resources/js/workspace.js')
@endpush

@section('workspace')
    <a class="workspace-skip-link" href="#workspace-content">Skip to content</a>
    <div class="workspace-shell">
        <aside class="workspace-sidebar" id="workspace-navigation" aria-label="Workspace navigation">
            <a class="workspace-brand" href="@yield('workspace-home', url('/'))">
                <img src="{{ asset('images/branding/AssocMap%20Logo.png') }}" alt="" width="48" height="48">
                <span><strong>AssocMap</strong><small>@yield('workspace-label', 'Workspace')</small></span>
            </a>

            <nav aria-label="Main navigation">
                <p class="workspace-nav-label">Workspace</p>
                @yield('workspace-navigation')
                <a class="workspace-nav-link" href="{{ route('account.security') }}" @if (request()->routeIs('account.security')) aria-current="page" @endif><x-workspace-icon name="officer" /> Account security</a>
            </nav>

            <div class="workspace-sidebar-footer">
                <span class="workspace-accent" aria-hidden="true"></span>
                <strong>Connected communities.<br>Shared progress.</strong>
                <p>Community livelihood monitoring</p>
                <p class="workspace-install-hint">Where supported, install AssocMap from your browser menu for a dedicated app window.</p>
            </div>
        </aside>

        <header class="workspace-topbar">
            <div class="workspace-topbar-title">
                <button class="workspace-menu-button" type="button" aria-controls="workspace-navigation" aria-expanded="false" hidden>
                    <x-workspace-icon name="menu" /> Menu
                </button>
                <span>@yield('workspace-label', 'Workspace')</span>
            </div>
            <div class="workspace-account">
                <span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth('web')->user()->first_name, 0, 1)) }}</span>
                <span class="workspace-account-name">{{ auth('web')->user()->first_name }}<small>@yield('workspace-role', 'Account')</small></span>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="workspace-sign-out" type="submit"><x-workspace-icon name="sign-out" /> Sign out</button>
                </form>
            </div>
        </header>

        <main class="workspace-main @yield('main-class')" id="workspace-content" tabindex="-1">
            @yield('content')
        </main>
    </div>
@endsection
