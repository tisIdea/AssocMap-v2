@extends('layouts.app')
@section('title', 'Accept Field Officer invitation')
@section('content')
    <h1>Accept Field Officer invitation</h1>
    <p>Invited email <strong>{{ $email }}</strong></p>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form method="POST" action="{{ route('account.invitation.accept', $token) }}">
        @csrf
        <label for="first_name">First name</label><input id="first_name" name="first_name" autocomplete="given-name" required>
        <label for="last_name">Last name</label><input id="last_name" name="last_name" autocomplete="family-name" required>
        @include('auth.password-fields')
        <button type="submit">Accept invitation</button>
    </form>
@endsection
