@extends(match ($user->staff_role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'Account security')
@section('content')
    <h1>Account security</h1>
    <p><a href="{{ route('account.login-history') }}">My login history</a></p>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach

    <section class="workspace-card workspace-form-card">
        <h2>Change password</h2>
        <form method="POST" action="{{ route('account.password.change') }}">
            @csrf
            <label for="password-current">Current password</label>
            <input id="password-current" name="current_password" type="password" autocomplete="current-password" required>
            @include('auth.password-fields')
            <button type="submit">Change password</button>
        </form>
    </section>

    <section class="workspace-card workspace-form-card">
        <h2>Change email</h2>
        <p>Current email <strong>{{ $user->email }}</strong></p>
        <p>Confirm the change from both mailboxes. Until then, use your current email to sign in.</p>
        <form method="POST" action="{{ route('account.email.request') }}">
            @csrf
            <label for="email-new">New email</label>
            <input id="email-new" name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email') }}" required>
            <label for="email-current-password">Current password</label>
            <input id="email-current-password" name="current_password" type="password" autocomplete="current-password" required>
            <button type="submit">Send confirmation links</button>
        </form>
    </section>
@endsection
