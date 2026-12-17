@extends('layouts.app')
@section('title', 'Confirm association membership')
@section('body-class', 'claim-page')
@push('styles') @vite(['resources/css/auth/member-claim.css', 'resources/css/membership-flow.css']) @endpush
@section('workspace')
    <x-membership-hero title="Confirm your AssocMap account" eyebrow="Member account confirmation" />
    <main>
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <div class="claim-verified">
        <label for="claim-email">Verified email</label>
        <input id="claim-email" type="email" value="{{ $claimEmail }}" readonly>
    </div>
    @if ($needsLogin)
        <p>Sign in to your existing account, then open this email link again to link your membership.</p>
        <p><a href="{{ route('account.login') }}">Sign in to your existing account</a></p>
    @else
        <form method="POST" action="{{ route('account.claim.complete', $token) }}">
            @csrf
            @unless ($signedIn) @include('auth.password-fields') @endunless
            <p>Your verification link can be used once.</p>
            <button type="submit">{{ $signedIn ? 'Link membership' : 'Save password and confirm membership' }}</button>
        </form>
    @endif
    </main>
@endsection
