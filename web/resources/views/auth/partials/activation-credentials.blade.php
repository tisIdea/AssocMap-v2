@if ($path !== 'email')
    <div class="activation-field">
        <label for="{{ $path }}-email">New login email</label>
        <input id="{{ $path }}-email" name="email" type="email" maxlength="254" autocomplete="email"
            value="{{ old('channel', old('activation_path')) === $path ? old('email') : '' }}" required>
    </div>
@endif
<div class="activation-field">
    <label for="{{ $path }}-password">Password</label>
    <input id="{{ $path }}-password" name="password" type="password" minlength="12" maxlength="72"
        autocomplete="new-password" aria-describedby="{{ $path }}-password-help" required>
    <p id="{{ $path }}-password-help">Use at least 12 characters.</p>
</div>
<div class="activation-field">
    <label for="{{ $path }}-password-confirmation">Confirm password</label>
    <input id="{{ $path }}-password-confirmation" name="password_confirmation" type="password" autocomplete="new-password" required>
</div>
