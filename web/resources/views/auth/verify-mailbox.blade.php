@extends('layouts.app')
@section('title', 'Verify recovery email')
@section('content')
    <h1>Verify recovery email</h1>
    <p>Confirm that you control your sign-in email and want to use it for password recovery.</p>
    <form method="POST" action="{{ $confirmationUrl }}">
        @csrf
        <button type="submit">Verify my email</button>
    </form>
@endsection
