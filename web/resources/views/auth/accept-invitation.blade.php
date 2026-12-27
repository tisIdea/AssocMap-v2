@extends('layouts.app')
@php($staffRole = $invitation->staff_role === 'admin' ? 'System Administrator' : 'Field Officer')
@section('title', 'Accept '.$staffRole.' invitation')
@section('content')
    <h1>Accept {{ $staffRole }} invitation</h1>
    <p>Invited email <strong>{{ $invitation->email }}</strong></p>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form method="POST" action="{{ $acceptanceUrl }}">
        @csrf
        <label for="first_name">First name</label><input id="first_name" name="first_name" autocomplete="given-name" required>
        <label for="last_name">Last name</label><input id="last_name" name="last_name" autocomplete="family-name" required>
        @include('auth.password-fields')
        <button type="submit">Accept invitation</button>
    </form>
@endsection
