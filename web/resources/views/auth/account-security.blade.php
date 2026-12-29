@extends(match ($user->staff_role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'My Profile')
@section('content')
    <div class="account-profile">
        <h1>My Profile</h1>
        <x-admin.feedback heading="Please check your account details." />

        <div class="profile-layout">
            <section class="workspace-card profile-summary" aria-label="Profile details">
                <div class="profile-identity">
                    <x-workspace-avatar :account="$user" />
                    <h2>{{ implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name], fn ($part) => filled($part))) }}</h2>
                </div>
                <dl>
                    <dt>Sign-in email</dt>
                    <dd>{{ $user->email }}</dd>
                </dl>
                @if ($user->email_verified_at)
                    <span class="profile-verified"><x-icon name="shield-check" width="18" height="18" /> Email verified</span>
                @else
                    <form class="profile-verification" method="POST" action="{{ route('account.mailbox.send') }}">
                        @csrf
                        <strong>Email not verified</strong>
                        <p>Verify this email to use it for password resets.</p>
                        <button class="workspace-button" type="submit">Send verification link</button>
                    </form>
                @endif
                <nav aria-label="Profile settings">
                    <a href="#change-email">Change email <x-icon name="chevron-right" width="18" height="18" /></a>
                    <a href="#change-password">Change password <x-icon name="chevron-right" width="18" height="18" /></a>
                </nav>
            </section>

            <div class="workspace-card profile-settings">
                <form method="POST" action="{{ route('account.email.request') }}" aria-labelledby="change-email">
                    @csrf
                    <h2 id="change-email" tabindex="-1">Change email</h2>
                    <p id="email-instructions">Confirm the links sent to both addresses within 24 hours. Until then, sign in with your current email.</p>
                    <label for="email-new">New email</label>
                    <input id="email-new" name="email" type="email" autocomplete="email" maxlength="255" value="{{ is_string(old('email')) ? old('email') : '' }}" aria-describedby="email-instructions" required>
                    <label for="email-current-password">Current password</label>
                    <input id="email-current-password" name="current_password" type="password" autocomplete="current-password" required>
                    <button class="workspace-button" type="submit">Send confirmation links</button>
                </form>

                <form method="POST" action="{{ route('account.password.change') }}" aria-labelledby="change-password">
                    @csrf
                    <h2 id="change-password" tabindex="-1">Change password</h2>
                    <label for="password-current">Current password</label>
                    <input id="password-current" name="current_password" type="password" autocomplete="current-password" required>
                    @include('auth.password-fields')
                    <button class="workspace-button" type="submit">Change password</button>
                </form>
            </div>
        </div>
    </div>
@endsection
