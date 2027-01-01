@if ($path === 'manual' || $activation['fishr_verified'])
    <div class="activation-field">
        <label for="{{ $path }}-email">New sign-in email</label>
        <input id="{{ $path }}-email" name="email" type="email" maxlength="254" autocomplete="email"
            value="{{ old('activation_path') === $path ? old('email') : '' }}" required>
    </div>
    @if ($path === 'manual')
        @include('auth.partials.membership-email', ['applicationEmail' => false])
    @endif
@endif
@include('auth.password-fields', ['passwordPrefix' => $path.'-'])
