@extends('layouts.app')
@section('title', 'Membership verification link unavailable')
@section('content')
    <h1>This verification link is unavailable</h1>
    <p>The link may have expired or already been used. Membership claim links expire after 24 hours and can be used once.</p>
    <p><a href="{{ route('account.signup') }}">Request a new verification link</a></p>
    <p><a href="{{ route('account.login') }}">Sign in if you already completed account setup</a></p>
@endsection
