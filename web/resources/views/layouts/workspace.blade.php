@extends('layouts.app')

@section('body-class', 'workspace-page')

@section('workspace-rail-control')
    <button class="workspace-rail-toggle" type="button" aria-controls="workspace-navigation"
        aria-expanded="true" aria-label="Collapse sidebar" title="Collapse sidebar" hidden>
        <x-icon name="panel-left" class="workspace-icon" width="20" height="20" />
    </button>
@endsection

@push('styles')
    @vite('resources/css/workspace.css')
@endpush

@push('scripts')
    @vite('resources/js/workspace.js')
@endpush

@section('workspace')
    @php
        $currentRoute = $__env->yieldContent('workspace-current-route', request()->route()->getName());
        $account = auth('web')->user();
        $showNavBadges = isset($workspaceBadgeEndpoint) && $account->exists && $account->role === \App\Models\AccountRole::Admin;
        $compactShell = $__env->hasSection('workspace-mobile-brand');
        $shortcuts = [
            ['My Profile', 'user', 'account.security'],
            ['Public project map', 'map', 'public.map'],
        ];
    @endphp
    <a class="workspace-skip-link" href="#workspace-content">Skip to content</a>
    <div class="workspace-shell">
        <header class="workspace-topbar">
            <div class="workspace-topbar-title">
                <button class="workspace-menu-button" type="button" aria-label="Menu" aria-controls="workspace-navigation" aria-expanded="false" hidden>
                    <x-workspace-icon name="menu" /> <span class="workspace-menu-label">Menu</span>
                </button>
                @unless ($compactShell)
                    @yield('workspace-rail-control')
                @endunless
                <span class="workspace-context">
                    <span class="workspace-context-role">@yield('workspace-context-label', $__env->yieldContent('workspace-label', 'Workspace'))</span>
                    <span class="workspace-context-page">@yield('title', 'Workspace')</span>
                </span>
                @if ($compactShell)
                    @yield('workspace-mobile-brand')
                @endif
            </div>
            <div class="workspace-account">
                <span class="workspace-notification-bell" aria-hidden="true">
                    <x-icon name="bell" class="workspace-icon" width="20" height="20" />
                </span>
                <a class="workspace-profile-link" href="{{ route('account.security') }}" aria-label="My Profile" title="My Profile"
                    @if (request()->routeIs('account.security')) aria-current="page" @endif>
                    <span class="workspace-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($account->first_name, 0, 1).($compactShell ? mb_substr($account->last_name ?? '', 0, 1) : '')) }}</span>
                    <span class="workspace-account-name">{{ $compactShell ? trim($account->first_name.' '.$account->last_name) : $account->first_name }}<small>@yield('workspace-role', 'Account')</small></span>
                </a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="workspace-sign-out" type="submit" aria-label="Sign out">
                        <x-workspace-icon name="sign-out" /> <span>Sign out</span>
                    </button>
                </form>
            </div>
        </header>

        <div class="workspace-scrim" hidden aria-hidden="true"></div>
        <aside class="workspace-sidebar" id="workspace-navigation" aria-label="Workspace navigation">
            <div class="workspace-sidebar-heading">
                <a class="workspace-brand" href="@yield('workspace-home', url('/'))"
                    aria-label="AssocMap workspace home" title="AssocMap workspace home">
                    <x-assocmap-mark />
                    <span><strong>AssocMap</strong><small>@yield('workspace-brand-label', $__env->yieldContent('workspace-label', 'Workspace'))</small></span>
                </a>
                @if ($compactShell)
                    @yield('workspace-rail-control')
                @endif
                <button class="workspace-drawer-close" type="button" hidden>Close menu</button>
            </div>

            <nav aria-label="Main navigation" @if ($showNavBadges) data-nav-badge-url="{{ $workspaceBadgeEndpoint }}" @endif>
                <x-workspace-navigation :current-route="$currentRoute" :groups="$workspaceNavigation" :collapsible="$collapsibleNavigation ?? true"
                    :route-parameters="$workspaceNavigationParameters ?? []" :show-badges="$showNavBadges" />
            </nav>
            @if (!$compactShell && ($showWorkspaceShortcuts ?? true))
                <nav aria-label="Account and public links">
                    <x-workspace-navigation :current-route="$currentRoute" :groups="['Account' => $shortcuts]" />
                </nav>
            @endif
        </aside>

        <main class="workspace-main @yield('main-class')" id="workspace-content" tabindex="-1">
            @yield('content')
        </main>
    </div>
@endsection
