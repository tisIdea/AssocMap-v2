@extends('layouts.app')
@section('title', 'Claim an association membership')
@section('content')
    <h1>Claim an association membership</h1>
    <p>Enter your name and email as they appear on the current association roster. If they match an eligible record, we will send a verification link.</p>
    @if (session('status')) <p class="status" role="status">{{ session('status') }}</p> @endif
    @foreach ($errors->all() as $error) <p class="error" role="alert">{{ $error }}</p> @endforeach
    <form method="POST" action="{{ route('account.signup.store') }}">
        @csrf
        <label for="full_name">Full name</label><input id="full_name" name="full_name" maxlength="255" autocomplete="name" required>
        <label for="association_id">Association</label>
        <select id="association_id" name="association_id" required>
            <option value="">Select an association</option>
            @foreach ($associations as $association)
                <option value="{{ $association->id }}">{{ $association->name }}</option>
            @endforeach
        </select>
        <label for="email">Email</label><input id="email" name="email" type="email" value="{{ $actor?->email }}" @readonly($actor) maxlength="255" autocomplete="email" required>
        <button type="submit">Submit claim</button>
    </form>
    <p><a href="{{ route($actor ? 'member.index' : 'account.login') }}">{{ $actor ? 'My memberships' : 'Sign in' }}</a></p>
@endsection
