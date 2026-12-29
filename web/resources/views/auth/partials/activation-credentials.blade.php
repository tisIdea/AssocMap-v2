@if ($path !== 'email')
    <div class="activation-field">
        <label for="{{ $path }}-email">New sign-in email</label>
        <input id="{{ $path }}-email" name="email" type="email" maxlength="254" autocomplete="email"
            value="{{ old('activation_path') === $path ? old('email') : '' }}" required>
    </div>
@endif
@include('auth.password-fields', ['passwordPrefix' => $path.'-'])
