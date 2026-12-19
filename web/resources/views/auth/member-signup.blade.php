@extends('layouts.app')

@section('title', $actor ? 'Claim an association membership' : 'Account activation')
@section('body-class', 'activation-page')

@section('workspace')
    @php
        $hasActivation = $activation && ! $actor;
        $signInUrl = route($actor ? 'member.index' : 'account.login');
        $signInLabel = $actor ? 'My memberships' : 'Back to sign in';
    @endphp

    <header class="activation-header">
        <a class="activation-brand" href="{{ route('home') }}">
            <span class="activation-brand-icon"><x-assocmap-logo alt="" /></span>
            <span><strong>AssocMap</strong><span>BFAR Region VII</span></span>
        </a>
        <a class="activation-header-link" href="{{ $signInUrl }}">{{ $actor ? 'My memberships' : 'Sign in' }}</a>
    </header>

    <main class="activation-main">
        <section class="activation-card" aria-labelledby="activation-title">
            <div class="activation-card-header">
                <span class="activation-emblem" aria-hidden="true"><x-workspace-icon name="members" /></span>
                <h1 id="activation-title">{{ $actor ? 'Claim an association membership' : 'Activate your Association Account' }}</h1>
                @if ($hasActivation)
                    <p>Verify your email to continue activating your account.</p>
                @else
                    <p>Choose your association first, then enter your details as they appear on the current association roster.</p>
                @endif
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
                @elseif ($hasActivation && $activationDeliveryFailed)
                    <p class="activation-feedback activation-feedback-error" role="alert">Could not send the code. Try again.</p>
                @endif

                @if ($hasActivation)
                    @if (! empty($activation['code_requested']) && ! $activationDeliveryFailed)
                        <form class="activation-form" method="POST" action="{{ route('account.signup.code.verify') }}">
                            @csrf
                            <div class="activation-field">
                                <label for="code">Six-digit verification code</label>
                                <p id="activation-code-help">Enter the code sent to {{ $activation['stage'] === 'roster' ? 'the email on your roster' : 'your sign-up email' }}.</p>
                                <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" aria-describedby="activation-code-help" required>
                            </div>
                            <button class="activation-button" type="submit">Verify code</button>
                        </form>
                    @endif

                    <form class="activation-form" method="POST" action="{{ route('account.signup.code.send') }}">
                        @csrf
                        @if (! isset($activation['stage']))
                            <div class="activation-field">
                                <label for="email">Email address</label>
                                <input id="email" name="email" type="email" maxlength="255" autocomplete="email" required>
                            </div>
                            <div class="activation-field">
                                <label for="password">Password</label>
                                <input id="password" name="password" type="password" minlength="12" maxlength="72" autocomplete="new-password" aria-describedby="activation-password-help" required>
                                <p id="activation-password-help">Use at least 12 characters.</p>
                            </div>
                            <div class="activation-field">
                                <label for="password_confirmation">Confirm password</label>
                                <input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
                            </div>
                        @elseif (empty($activation['code_requested']) || $activationDeliveryFailed)
                            <p>{{ $activation['stage'] === 'roster' ? 'Request a code for the email already on your roster.' : 'Request a code for the email you entered for sign-up.' }}</p>
                        @endif
                        <button class="activation-button @if (! empty($activation['code_requested']) && ! $activationDeliveryFailed) activation-button-secondary @endif" type="submit">
                            {{ empty($activation['code_requested']) ? 'Send verification code' : 'Resend verification code' }}
                        </button>
                    </form>

                    <details class="activation-restart">
                        <summary>Start sign-up again</summary>
                @endif

                <form class="activation-form" method="POST" action="{{ route('account.signup.store') }}">
                    @csrf
                    <div class="activation-field">
                        <label for="association_id">Association <span aria-hidden="true">*</span></label>
                        <select id="association_id" name="association_id" required>
                            <option value="">Select an association</option>
                            @foreach ($associations as $association)
                                <option value="{{ $association->id }}" @selected(old('association_id') === $association->id)>{{ $association->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="activation-fields activation-given-names">
                        <div class="activation-field">
                            <label for="first_name">First name <span aria-hidden="true">*</span></label>
                            <input id="first_name" name="first_name" value="{{ old('first_name') }}" placeholder="e.g. Elena" maxlength="255" autocomplete="given-name" required>
                        </div>
                        <div class="activation-field">
                            <label for="middle_name">Middle name <small>(optional)</small></label>
                            <input id="middle_name" name="middle_name" value="{{ old('middle_name') }}" placeholder="e.g. Santos" maxlength="255" autocomplete="additional-name">
                        </div>
                    </div>
                    <div class="activation-fields @if (! $actor) activation-family-name @endif">
                        <div class="activation-field">
                            <label for="last_name">Last name <span aria-hidden="true">*</span></label>
                            <input id="last_name" name="last_name" value="{{ old('last_name') }}" placeholder="e.g. Reyes" maxlength="255" autocomplete="family-name" required>
                        </div>
                        @unless ($actor)
                            <div class="activation-field">
                                <label for="suffix">Suffix <small>(optional)</small></label>
                                <input id="suffix" name="suffix" value="{{ old('suffix') }}" placeholder="Jr., Sr., III" maxlength="30" autocomplete="honorific-suffix">
                            </div>
                        @endunless
                    </div>
                    @if ($actor)
                        <div class="activation-field">
                            <label for="claim-email">Email address</label>
                            <input id="claim-email" name="email" type="email" value="{{ $actor->email }}" readonly maxlength="255" autocomplete="email" required>
                        </div>
                    @else
                        <div class="activation-field">
                            <label for="birth_date">Birthdate <span aria-hidden="true">*</span></label>
                            <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}" autocomplete="bday" required>
                        </div>
                    @endif
                    <button class="activation-button" type="submit">
                        <x-workspace-icon name="members" />
                        {{ $actor ? 'Submit claim' : 'Check membership' }}
                    </button>
                </form>

                @if ($hasActivation)
                    </details>
                @endif
            </div>

            <footer class="activation-footer">
                @unless ($actor)
                    <span>Already activated your account?</span>
                @endunless
                <a href="{{ $signInUrl }}">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="m12 5-7 7 7 7M5 12h14" /></svg>
                    {{ $signInLabel }}
                </a>
            </footer>
        </section>
    </main>
@endsection
