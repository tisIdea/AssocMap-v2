@extends('layouts.activation')

@php
    $hasActivation = $activation && ! $actor && request()->query('step') !== 'identity';
@endphp

@section('title', $actor ? 'Link an association membership' : 'Activate your Association Account')
@section('description')
    @if ($hasActivation)
        @if ($activation['email'])
            Verify your association identity using the email on file.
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
            $preferred = $activation['email'] ? 'email' : 'manual';
            $open = old('activation_path', $channel ? null : $preferred);
        @endphp
        @if (! $errors->any() && $activationDeliveryFailed)
            <p class="activation-feedback activation-feedback-error" role="alert">Could not send the code. Try again.</p>
        @endif
        <dl class="activation-contacts">
            <div>
                <dt>Email on file</dt>
                <dd>{{ $activation['email'] ?? ($activation['has_email'] ? 'Unavailable for verification' : 'None on file') }}</dd>
            </div>
        </dl>

        @if ($channel)
            @if (! $activationDeliveryFailed)
                <form class="activation-form" method="POST" action="{{ route('account.signup.code.verify') }}">
                    @csrf
                    <div class="activation-field">
                        <label for="code">Verification code</label>
                        <p id="activation-code-help">Enter the latest six-digit code sent to {{ $activation['email'] }}. It expires in 10 minutes.</p>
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
            @continue($path === 'email' && ! $activation['email'])
            <details class="activation-method" name="activation-channel" @if ($open === $path) open @endif>
                <summary>
                    {{ $channel === $path ? 'Change password and request a new code' : $label }}
                    <x-icon name="chevron-down" width="18" height="18" />
                </summary>
                <form class="activation-form" method="POST" action="{{ route($path === 'manual' ? 'account.signup.manual' : 'account.signup.code.send') }}">
                    @csrf
                    <input type="hidden" name="activation_path" value="{{ $path }}">
                    @if ($path === 'manual')
                        <p>An administrator will review your request. We’ll email you when you can sign in.</p>
                        @if ($activation['email'])
                            <label class="activation-confirm">
                                <input type="checkbox" name="contacts_unavailable" value="1" @checked(old('contacts_unavailable') === '1') required>
                                I cannot access the email on file.
                            </label>
                        @endif
                    @else
                        <input type="hidden" name="channel" value="email">
                        <p>We’ll send a code to {{ $activation['email'] }}. Use this email to sign in after verification.</p>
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
        <a href="{{ route('account.signup', ['step' => 'identity']) }}">Change membership details</a>
    @elseif (! $actor)
        <a href="{{ route('recovery.show', ['activation' => 'pending']) }}">Cancel or restart a pending sign-up</a>
    @endif
@endsection
