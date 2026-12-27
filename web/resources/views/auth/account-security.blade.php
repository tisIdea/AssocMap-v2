@extends(match ($user->staff_role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'My Profile')
@section('content')
    <div class="admin-record-sections">
        <h1>My Profile</h1>
        <x-admin.feedback />

        <section class="workspace-card workspace-form-card" aria-label="Profile details">
            <dl class="admin-record-facts">
                <div><dt>Name</dt><dd>{{ implode(' ', array_filter([$user->first_name, $user->middle_name, $user->last_name], fn ($part) => filled($part))) }}</dd></div>
                <div><dt>Sign-in email</dt><dd>{{ $user->email }}</dd></div>
            </dl>
            @if (!$user->email_verified_at)
                <form method="POST" action="{{ route('account.mailbox.send') }}">
                    @csrf
                    <p>Verify your sign-in email before you can use it to reset your password.</p>
                    <button type="submit">Send verification link</button>
                </form>
            @endif
            <div class="admin-record-actions admin-record-panel-actions">
                <a class="workspace-button" href="#change-email">Change Email</a>
                <a class="workspace-button" href="#change-password">Change Password</a>
            </div>
        </section>

        <section class="workspace-card workspace-form-card" aria-labelledby="change-email">
            <h2 id="change-email">Change email</h2>
            <p>Confirm the change from both mailboxes. Until then, use your current email to sign in.</p>
            <form method="POST" action="{{ route('account.email.request') }}">
                @csrf
                <label for="email-new">New email</label>
                <input id="email-new" name="email" type="email" autocomplete="email" maxlength="255" value="{{ is_string(old('email')) ? old('email') : '' }}" required>
                <label for="email-current-password">Current password</label>
                <input id="email-current-password" name="current_password" type="password" autocomplete="current-password" required>
                <button type="submit">Send confirmation links</button>
            </form>
        </section>

        <section class="workspace-card workspace-form-card" aria-labelledby="change-password">
            <h2 id="change-password">Change password</h2>
            <form method="POST" action="{{ route('account.password.change') }}">
                @csrf
                <label for="password-current">Current password</label>
                <input id="password-current" name="current_password" type="password" autocomplete="current-password" required>
                @include('auth.password-fields')
                <button type="submit">Change password</button>
            </form>
        </section>
    </div>
@endsection
