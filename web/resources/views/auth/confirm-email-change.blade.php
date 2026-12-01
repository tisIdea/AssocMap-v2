@extends('layouts.app')
@section('title', 'Confirm email change')
@section('content')
    <h1>Confirm email change</h1>
    <p>Confirm that you control the {{ $side === 'old' ? 'current' : 'new' }} email address for this change.</p>
    @error('email') <p class="error" role="alert">{{ $message }}</p> @enderror
    <form method="POST" action="{{ route('account.email.apply', ['side' => $side, 'token' => $token]) }}">
        @csrf
        <button type="submit">Confirm this mailbox</button>
    </form>
@endsection
