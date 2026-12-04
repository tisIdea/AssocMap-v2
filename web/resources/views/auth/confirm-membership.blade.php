@extends('layouts.app')
@section('title', 'Confirm association membership')
@section('content')
    <h1>Confirm association membership</h1>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    @if ($needsLogin)
        <p><a href="{{ route('account.login') }}">Sign in to your existing account</a>, then open this email link again.</p>
    @else
        <form method="POST" action="{{ route('account.claim.complete', $token) }}">
            @csrf
            @unless ($signedIn) @include('auth.password-fields') @endunless
            <button type="submit">Confirm membership</button>
        </form>
    @endif
@endsection
