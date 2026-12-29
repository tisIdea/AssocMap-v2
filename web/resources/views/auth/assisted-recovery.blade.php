@extends('layouts.activation')

@php($pending = ! $token && request()->query('activation') === 'pending')

@section('title', $token ? 'Set a new password' : ($pending ? 'Cancel or restart a pending sign-up' : 'Recover account'))
@section('description')
    @if ($token)
        Confirm your replacement email and choose a new password. Previous sessions will end.
    @elseif ($pending)
        Use the details you submitted for administrator review. Both options cancel the pending request.
    @else
        If you can access your sign-in email, request a password reset link.
    @endif
@endsection

@section('content')
    @if ($token)
        <form class="activation-form" method="POST" action="{{ route('recovery.apply', $token) }}">
            @csrf
            @include('auth.password-fields')
            <button class="activation-button" type="submit">Confirm and update password</button>
        </form>
    @elseif ($pending)
        <form class="activation-form" method="POST" action="{{ route('recovery.cancelActivation') }}">
            @csrf
            <div class="activation-field">
                <label for="pending-email">Email used for sign-up</label>
                <input id="pending-email" type="email" name="email" autocomplete="email" maxlength="254" required>
            </div>
            <div class="activation-field">
                <label for="pending-password">Sign-up password</label>
                <input id="pending-password" type="password" name="password" autocomplete="current-password" required>
            </div>
            <div class="activation-field">
                <label for="pending-birth-date">Birthdate</label>
                <input id="pending-birth-date" type="date" name="birth_date" autocomplete="bday" required>
            </div>
            <div class="activation-field">
                <label for="pending-reason">Reason for cancellation</label>
                <input id="pending-reason" name="reason" maxlength="500" required>
            </div>
            <button class="activation-button" type="submit" name="action" value="restart">Cancel and restart sign-up</button>
            <button class="activation-button activation-button-secondary" type="submit" name="action" value="cancel">Cancel request only</button>
        </form>
    @else
        <p>Lost access to your email? Contact a system administrator to verify your identity. They can send a confirmation link to your new email so you can set a new password.</p>
        <a class="activation-button" href="{{ route('account.password.forgot') }}">Reset password by email</a>
    @endif
@endsection

@section('activation-links')
    @if ($pending)
        <a href="{{ route('account.signup') }}">Back to activation</a>
    @elseif (! $token)
        <a href="{{ route('recovery.show', ['activation' => 'pending']) }}">Cancel or restart a pending sign-up</a>
    @endif
@endsection
