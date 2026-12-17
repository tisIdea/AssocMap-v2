@extends('layouts.app')
@section('title', 'Membership verification link unavailable')
@section('body-class', 'claim-page')
@push('styles') @vite(['resources/css/auth/member-claim.css', 'resources/css/membership-flow.css']) @endpush
@section('workspace')
    <x-membership-hero title="This verification link is unavailable" eyebrow="Member account verification" />
    <main>
    <p>The link may have expired or already been used. Membership claim links expire after 24 hours and can be used once.</p>
    <p><a href="{{ route('account.signup') }}">Request a new verification link</a></p>
    <p><a href="{{ route('account.login') }}">Sign in if you already completed account setup</a></p>
    </main>
@endsection
