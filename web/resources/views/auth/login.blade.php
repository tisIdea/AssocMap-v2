@extends('layouts.app')

@section('title', 'Sign in')
@section('body-class', 'public-page staff-login-page')

@push('styles')
    @vite('resources/css/staff-login.css')
@endpush

@push('scripts')
    <script src="{{ asset('js/staff-login.js') }}" defer></script>
@endpush

@section('content')
    <div id="main-content" class="staff-login-main">
        <div class="staff-login-shell">
        <div class="staff-login-wrap">

            <div class="staff-login-brand">
                <a href="{{ route('home') }}" class="public-brand public-brand-official assocmap-brand-link" aria-label="AssocMap home">
                    <span class="staff-login-emblem" aria-hidden="true">
                        <x-assocmap-logo />
                    </span>
                    <x-assocmap-wordmark />
                </a>
            </div>

            <section class="staff-login-card" aria-labelledby="staff-login-title">
                <h1 id="staff-login-title">{{ $accountPortal ? 'Sign in' : 'Welcome back' }}</h1>

                <p class="staff-login-intro">
                    Sign in to access your authorized AssocMap workspace.
                </p>

                @if (session('status'))
                    <p class="login-status" role="status">{{ session('status') }}</p>
                @endif

                @error('login')
                    <p class="login-error" role="alert">{{ $message }}</p>
                @enderror

                <form method="POST" action="{{ route($accountPortal ? 'account.login.store' : 'login.store') }}" aria-describedby="staff-login-note">
                    @csrf

                    <!-- Work Email -->
                    <div class="staff-login-field">
                        <label for="staff-email">Email</label>

                        <div class="staff-input-wrap">
                            <svg class="staff-field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="3" y="5" width="18" height="14" rx="2"/>
                                <path d="m3 7 9 6 9-6"/>
                            </svg>

                            <input
                                id="staff-email"
                                name="email"
                                type="email"
                                value="{{ is_string(old('email')) ? old('email') : '' }}"
                                autocomplete="username"
                                maxlength="255"
                                autofocus
                                autocapitalize="none"
                                spellcheck="false"
                                placeholder="name@organization.com"
                                @if($errors->has('email')) aria-invalid="true" aria-describedby="staff-email-error" @endif
                                required
                            >
                        </div>

                        @error('email')
                            <div id="staff-email-error" class="login-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <!-- Password -->
                    <div class="staff-login-field">
                        <label for="staff-password">Password</label>

                        <div class="staff-input-wrap staff-password-control">
                            <svg class="staff-field-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="5" y="10" width="14" height="11" rx="2"/>
                                <path d="M8 10V7a4 4 0 0 1 8 0v3"/>
                            </svg>

                            <input
                                id="staff-password"
                                name="password"
                                type="password"
                                autocomplete="current-password"
                                placeholder="Enter password"
                                @if($errors->has('password')) aria-invalid="true" aria-describedby="staff-password-error" @endif
                                required
                            >

                            <button
                                id="staff-password-toggle"
                                type="button"
                                class="staff-password-toggle"
                                aria-controls="staff-password"
                                aria-label="Show password"
                                hidden
                            >
                                <x-icon name="eye" />
                                <span>Show</span>
                            </button>
                        </div>

                        @error('password')
                            <div id="staff-password-error" class="login-error" role="alert">{{ $message }}</div>
                        @enderror
                    </div>

                    <!-- Sign In -->
                    <button
                        type="submit"
                        class="public-button public-button-primary staff-sign-in"
                        aria-describedby="staff-login-note"
                    >
                        <span>Sign In to Workspace</span>
                        <x-icon name="arrow" />
                    </button>

                    <div class="staff-login-support">
                        <div id="staff-login-note" class="staff-login-status-badge" role="note">
                            <svg class="staff-login-status-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.9" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <rect x="5" y="10" width="14" height="10" rx="2"></rect>
                                <path d="M8 10V7a4 4 0 0 1 8 0v3"></path>
                            </svg>
                            <span>{{ $accountPortal ? 'Field Officers and association members' : 'Authorized administrator accounts only' }}</span>
                        </div>
                    </div>
                </form>

                <nav class="staff-login-links" aria-label="Account help">
                    <a href="{{ route('account.password.forgot') }}">Forgot your password?</a>
                    <a href="{{ route($accountPortal ? 'login' : 'account.login') }}">{{ $accountPortal ? 'Administrator sign-in' : 'Field Officer and member sign-in' }}</a>
                    <a href="{{ route('account.signup') }}">Claim an association membership</a>
                    <a href="{{ route('public.map') }}">View public project map</a>
                </nav>
            </section>
        </div>
        <div class="staff-login-photo" aria-hidden="true"></div>
        </div>
    </div>
@endsection
