@extends('layouts.app')
@section('title', 'Claim an association membership')
@section('body-class', 'claim-page')
@push('styles') @vite(['resources/css/auth/member-claim.css', 'resources/css/membership-flow.css']) @endpush
@section('workspace')
    <x-membership-hero title="Claim your membership" eyebrow="Automatic roster match" brand="Automatic Member Account Claim"
        description="For approved applicants and existing roster members. AssocMap checks your details against the association roster.">
        <a href="{{ route('public.application.tracking') }}"><x-icon name="magnifying-glass" stroke-width="1.5" class="size-[18px]" /> Track your application</a>
    </x-membership-hero>
    <main>
    <p>Enter your name and email as they appear on the roster. If they match an eligible record, we will send a verification link.</p>
    @if (session('status')) <p class="status" role="status">{{ session('status') }}</p> @endif
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form method="POST" action="{{ route('account.signup.store') }}">
        @csrf
        <label for="association_id">Association <span class="claim-required" aria-hidden="true">*</span></label>
        <select id="association_id" name="association_id" required>
            <option value="">Select an association</option>
            @foreach ($associations as $association)
                <option value="{{ $association->id }}" @selected(old('association_id') == $association->id)>{{ $association->name }}</option>
            @endforeach
        </select>
        <label for="full_name">Full name <span class="claim-required" aria-hidden="true">*</span></label>
        <input id="full_name" name="full_name" value="{{ old('full_name') }}" maxlength="255" autocomplete="name" required>
        <label for="email">Email address <span class="claim-required" aria-hidden="true">*</span></label>
        <input id="email" name="email" type="email" value="{{ $actor?->email ?? old('email') }}" @readonly($actor) maxlength="255" autocomplete="email" required>
        <button type="submit">Submit membership claim</button>
    </form>
    <p><a href="{{ route($actor ? 'member.index' : 'account.login') }}">{{ $actor ? 'My memberships' : 'Sign in' }}</a></p>
    </main>
@endsection
