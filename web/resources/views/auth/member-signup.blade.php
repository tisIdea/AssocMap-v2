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
        <a class="block p-3 text-blue-800 underline" href="{{ route('recovery.show') }}">Cancel or restart a pending sign-up</a>
        <section class="activation-card" aria-labelledby="activation-title">
            <div class="activation-card-header">
                <span class="activation-emblem" aria-hidden="true"><x-workspace-icon name="members" /></span>
                <h1 id="activation-title">{{ $actor ? 'Claim an association membership' : 'Activate your Association Account' }}</h1>
                @if ($hasActivation)
                    <p>Choose how to verify your roster identity.</p>
                @elseif ($actor)
                    <p>Enter your roster name. If your account email matches, we’ll send a link you can use once within 24 hours.</p>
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
                    <div class="activation-form">
                        <p>Roster email<br><strong>{{ $activation['email'] ?? ($activation['has_email'] ? 'On file, unavailable for verification' : 'None on file') }}</strong></p>
                        <p>Roster phone<br><strong>{{ $activation['phone'] ?? ($activation['has_phone'] ? 'On file, unavailable for SMS' : 'None on file') }}</strong></p>
                    </div>

                    @if ($activation['channel'])
                        @if (! $activationDeliveryFailed)
                            <form class="activation-form" method="POST" action="{{ route('account.signup.code.verify') }}">
                                @csrf
                                <div class="activation-field">
                                    <label for="code">Verification code</label>
                                    <p id="activation-code-help">Enter the latest six-digit code sent to {{ $activation[$activation['channel'] === 'sms' ? 'phone' : 'email'] }}. It expires in 10 minutes. Wait one minute before requesting another.</p>
                                    <input id="code" name="code" type="text" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" aria-describedby="activation-code-help" required>
                                </div>
                                <button class="activation-button" type="submit">Verify code and sign in</button>
                            </form>
                        @endif
                        <form class="activation-form" method="POST" action="{{ route('account.signup.code.send') }}">
                            @csrf
                            <input type="hidden" name="channel" value="{{ $activation['channel'] }}">
                            <button class="activation-button activation-button-secondary" type="submit">
                                Resend {{ $activation['channel'] === 'sms' ? 'SMS' : 'email' }} code
                            </button>
                        </form>
                    @endif

                    @if ($activation['email'])
                        <details class="activation-restart" name="activation-channel" @if (! $activation['channel'] && old('channel', 'email') === 'email' && old('activation_path') !== 'manual') open @endif>
                            <summary>Verify via roster email</summary>
                            <form class="activation-form" method="POST" action="{{ route('account.signup.code.send') }}">
                                @csrf
                                <input type="hidden" name="channel" value="email">
                                @include('auth.partials.activation-credentials', ['path' => 'email'])
                                <button class="activation-button" type="submit">Send Email OTP</button>
                            </form>
                        </details>
                    @endif

                    @if ($activation['phone'])
                        <details class="activation-restart" name="activation-channel" @if (old('channel') === 'sms' || (! $activation['channel'] && ! $activation['email'] && old('activation_path') !== 'manual')) open @endif>
                            <summary>{{ $activation['email'] ? 'I cannot access my roster email. Use SMS to update it' : 'Verify via roster SMS and add an email' }}</summary>
                            <form class="activation-form" method="POST" action="{{ route('account.signup.code.send') }}">
                                @csrf
                                <input type="hidden" name="channel" value="sms">
                                @include('auth.partials.activation-credentials', ['path' => 'sms'])
                                <button class="activation-button" type="submit">Send SMS OTP</button>
                            </form>
                        </details>
                    @endif

                    <details class="activation-restart" name="activation-channel" @if ((! $activation['email'] && ! $activation['phone']) || old('activation_path') === 'manual') open @endif>
                        <summary>Request admin review if you cannot access either roster contact</summary>
                        <form class="activation-form" method="POST" action="{{ route('account.signup.manual') }}">
                            @csrf
                            <input type="hidden" name="activation_path" value="manual">
                            <p>Your account will be pending until a system administrator reviews your request.</p>
                            @if ($activation['email'] || $activation['phone'])
                                <label><input type="checkbox" name="contacts_unavailable" value="1" required> I cannot access any of my roster contacts.</label>
                            @endif
                            @include('auth.partials.activation-credentials', ['path' => 'manual'])
                            <button class="activation-button" type="submit">Submit for admin review</button>
                        </form>
                    </details>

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
                            <input id="birth_date" name="birth_date" type="date" value="{{ old('birth_date') }}"
                                max="{{ $latestEligibleBirthDate }}" autocomplete="bday" aria-describedby="activation-age-help" required>
                            <p id="activation-age-help">You must be at least 18 years old.</p>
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
