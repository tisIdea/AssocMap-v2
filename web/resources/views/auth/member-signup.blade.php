@extends('layouts.activation')

@php
    $hasActivation = $activation && ! $actor;
    $rosterEmail = $hasActivation && $activation['email'] && ! $activation['email_conflict'];
    $needsFishR = $hasActivation && $activation['can_use_fishr'] && ! $activation['fishr_verified'];
@endphp

@section('title', $actor ? 'Link an association membership' : 'Activate your Association Account')
@section('description')
    @if ($hasActivation)
        @if ($activationDeliveryFailed)
            Request another code or choose administrator review.
        @elseif ($activation['channel'])
            Check your inbox to finish activating your account.
        @elseif ($needsFishR)
            Your roster has no email on file. Enter your FishR number to set up a sign-in email.
        @elseif ($activation['fishr_verified'])
            Your FishR number matches. Choose a personal email and password to finish signing up.
        @elseif ($rosterEmail)
            Verify your association identity using the email on file.
        @elseif ($activation['email_conflict'])
            This email cannot be used for automatic activation. Verify a different personal email and request administrator review.
        @else
            Your association has no usable email on file. Enter an email you can access for administrator review.
        @endif
    @elseif ($actor)
        Enter your name as listed by your association. If your email matches, we’ll send a one-time link valid for 24 hours.
    @else
        Select your association and enter your details as they appear in its membership records.
    @endif
@endsection

@section('content')
    @if (! $hasActivation)
        @include('auth.partials.activation-identity')
    @else
        @php
            $channel = $activation['channel'];
            $preferred = $rosterEmail || $activation['fishr_verified'] ? 'email' : ($needsFishR ? null : 'manual');
            $open = old('activation_path', $channel ? null : $preferred);
        @endphp
        @if (! $errors->any() && $activationDeliveryFailed)
            <p class="activation-feedback activation-feedback-error" role="alert">Could not send the code. Try again.</p>
        @endif
        @if ($needsFishR)
            <form class="activation-form" method="POST" action="{{ route('account.signup.fishr') }}">
                @csrf
                <div class="activation-field">
                    <label for="activation-fishr">FishR registration number</label>
                    <input id="activation-fishr" name="activation_fishr" maxlength="100" autocomplete="off"
                           spellcheck="false" required aria-describedby="fishr-help">
                    <p id="fishr-help">Enter the number as recorded by your association. If you don’t have it, request review below.</p>
                </div>
                <button class="activation-button" type="submit">Verify FishR number</button>
            </form>
        @elseif (! $activation['fishr_verified'] && ! $channel)
            <dl class="activation-contacts">
                <div>
                    <dt>Email on file</dt>
                    <dd>{{ $activation['email'] ?? ($activation['has_email'] ? 'Unavailable for verification' : 'None on file') }}</dd>
                </div>
            </dl>
        @endif

        @if ($channel)
            @if (! $activationDeliveryFailed)
                <form class="activation-form" method="POST" action="{{ route('account.signup.code.verify') }}">
                    @csrf
                    <div class="activation-field">
                        <label for="code">Verification code</label>
                        <p id="activation-code-help">Enter the latest six-digit code sent to {{ $activation['destination'] }}. It expires in 10 minutes.</p>
                        <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" aria-describedby="activation-code-help" required>
                    </div>
                    <button class="activation-button" type="submit">Verify code and sign in</button>
                </form>
            @endif
            <form class="activation-form" method="POST" action="{{ route('account.signup.code.send') }}">
                @csrf
                <input type="hidden" name="channel" value="email">
                <button class="activation-button activation-button-secondary" type="submit">
                    Resend email code
                </button>
                <p>Wait one minute before requesting another code.</p>
            </form>
        @endif

        @foreach (['email' => 'Verify by email', 'manual' => 'Request administrator review'] as $path => $label)
            @continue($path === 'email' && ! $rosterEmail && ! $activation['fishr_verified'])
            <details class="activation-method" name="activation-channel" @if ($open === $path) open @endif>
                <summary>
                    {{ $channel === $path ? ($activation['fishr_verified'] ? 'Change email or password' : 'Change password and request a new code') : $label }}
                    <x-icon name="chevron-down" width="18" height="18" />
                </summary>
                <form class="activation-form" method="POST" action="{{ route($path === 'manual' ? 'account.signup.manual' : 'account.signup.code.send') }}">
                    @csrf
                    <input type="hidden" name="activation_path" value="{{ $path }}">
                    @if ($path === 'manual')
                        <p>An administrator will review your request. We’ll email you when you can sign in.</p>
                        @if ($rosterEmail)
                            <label class="activation-confirm">
                                <input type="checkbox" name="contacts_unavailable" value="1" @checked(old('contacts_unavailable') === '1') required>
                                I cannot access the email on file.
                            </label>
                        @endif
                    @else
                        <input type="hidden" name="channel" value="email">
                        @if ($activation['fishr_verified'])
                            <p>Use an email only you can access. We’ll send a six-digit code to verify it.</p>
                        @else
                            <p>We’ll send a code to {{ $activation['email'] }}. Use this email to sign in after verification.</p>
                        @endif
                    @endif
                    @include('auth.partials.activation-credentials', ['path' => $path])
                    <button class="activation-button" type="submit">
                        {{ $path === 'email' ? 'Send email code' : 'Submit for admin review' }}
                    </button>
                </form>
            </details>
        @endforeach
    @endif
@endsection

@section('activation-links')
    @if ($hasActivation)
        <form method="POST" action="{{ route('account.signup.restart') }}">
            @csrf
            <button class="activation-restart" type="submit"><x-icon name="back" /> Start over</button>
        </form>
    @elseif (! $actor)
        <a href="{{ route('recovery.show', ['activation' => 'pending']) }}">Cancel or restart a pending sign-up</a>
    @endif
@endsection
