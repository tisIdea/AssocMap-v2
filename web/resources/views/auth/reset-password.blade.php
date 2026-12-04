@extends('layouts.app')
@section('title', 'Set a new password')
@section('content')
    <h1>Set a new password</h1>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form method="POST" action="{{ route('account.password.apply', $token) }}">
        @csrf
        <label for="email">Account email</label>
        <input id="email" name="email" type="email" autocomplete="email" maxlength="255" value="{{ old('email', $email) }}" required>
        @include('auth.password-fields')
        <button type="submit">Reset password</button>
    </form>
@endsection
