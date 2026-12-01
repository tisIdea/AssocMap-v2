@extends('layouts.app')
@section('title', 'Reset your password')
@section('content')
    <h1>Reset your password</h1>
    @if (session('status')) <p role="status">{{ session('status') }}</p> @endif
    @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
    <form method="POST" action="{{ route('account.password.request') }}">
        @csrf
        <label for="email">Account email</label>
        <input id="email" name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email') }}" required>
        <button type="submit">Send reset link</button>
    </form>
    <p><a href="{{ route('account.login') }}">Back to sign in</a></p>
@endsection
