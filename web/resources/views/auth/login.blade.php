@extends('layouts.app')

@section('title', 'Sign in')

@section('body-class', 'login-page')
@section('main-class', 'login-shell')

@push('styles')
    @vite('resources/css/auth/login.css')
@endpush

@section('content')
    <div class="login-panel">
        <div class="login-brand">
            @if (is_file(public_path('images/branding/AssocMap Logo.png')))
                <img src="{{ asset('images/branding/AssocMap%20Logo.png') }}"
                     alt="AssocMap" class="login-logo">
            @else
                <span class="login-brand-name">AssocMap</span>
            @endif
        </div>

        <section class="login-card" aria-labelledby="login-heading">
            <header class="login-header">
                <span class="login-accent" aria-hidden="true"></span>
                <h1 id="login-heading">Sign in</h1>
                <p>Welcome back. Sign in to your AssocMap account.</p>
            </header>

            @if (session('status'))
                <p class="status" role="status">{{ session('status') }}</p>
            @endif
            @error('login')
                <p class="error" role="alert">{{ $message }}</p>
            @enderror

            <form method="POST" action="{{ route($accountPortal ? 'account.login.store' : 'login.store') }}">
                @csrf
                @php($email = old('email'))

                <div class="login-field">
                    <label for="email">Email</label>
                    <input id="email" name="email" type="email" value="{{ is_string($email) ? $email : '' }}"
                           autocomplete="username" maxlength="255" required autofocus
                           @error('email') aria-invalid="true" aria-describedby="email-error" @enderror>
                    @error('email')
                        <p id="email-error" class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="login-field">
                    <label for="password">Password</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required
                           @error('password') aria-invalid="true" aria-describedby="password-error" @enderror>
                    @error('password')
                        <p id="password-error" class="error" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <button type="submit">Sign in</button>
            </form>
            <p><a href="{{ route('account.password.forgot') }}">Forgot your password?</a></p>
            <p><a href="{{ route($accountPortal ? 'login' : 'account.login') }}">{{ $accountPortal ? 'Administrator sign-in' : 'Field Officer and member sign-in' }}</a></p>
            <p><a href="{{ route('account.signup') }}">Claim an association membership</a></p>
            <p><a href="{{ route('public.map') }}">View public project map</a></p>
        </section>
        <p class="login-footer">AssocMap &middot; Community livelihood monitoring</p>
    </div>

    <div class="login-photo" role="img" aria-label="Coastal islands and boats on blue water"></div>
@endsection
