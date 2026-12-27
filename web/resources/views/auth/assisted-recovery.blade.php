@extends('layouts.public')
@section('title','Recover account')
@section('content')
@php
    $input='block min-h-11 w-full rounded-lg border border-slate-400 px-3';
    $button='min-h-11 rounded-lg bg-blue-800 px-4 font-semibold text-white';
@endphp
<main class="mx-auto max-w-lg space-y-5 px-4 py-8 text-slate-800">
    <a class="text-blue-800 underline" href="{{ route('account.login') }}">Back to sign in</a>
    <h1 class="text-2xl font-bold">Recover account</h1>
    @if(session('status'))<p role="status">{{ session('status') }}</p>@endif
    @if($errors->any())<p role="alert">{{ $errors->first() }}</p>@endif
    @if($token)
        <form class="grid gap-4" method="post" action="{{ route('recovery.apply',$token) }}">
            @csrf
            <p>Confirm your replacement mailbox with a new password of at least 12 characters. Previous sessions will end.</p>
            <label>New password<input type="password" class="{{ $input }}" name="password" required autocomplete="new-password"></label>
            <label>Confirm password<input type="password" class="{{ $input }}" name="password_confirmation" required autocomplete="new-password"></label>
            <button class="{{ $button }}">Confirm and update password</button>
        </form>
    @else
        <p>Members can use a phone verified during activation. If you cannot use that phone, or you are a staff member, contact another administrator for identity review.</p>
        <form class="grid gap-3" method="post" action="{{ route('recovery.send') }}">
            @csrf
            <label>Registered email<input type="email" class="{{ $input }}" name="email" required></label>
            <button class="{{ $button }}">Send recovery code by SMS</button>
        </form>
        @if(session()->has('recovery_sms'))
            <form class="grid gap-3" method="post" action="{{ route('recovery.verify') }}">
                @csrf
                <label>Eight-digit code<input class="{{ $input }}" name="code" required autocomplete="one-time-code" inputmode="numeric"></label>
                <label>Replacement email<input class="{{ $input }}" type="email" required name="replacement"></label>
                <button class="{{ $button }}">Verify and send confirmation</button>
            </form>
        @endif
        <details class="border-t pt-4">
            <summary class="cursor-pointer font-semibold">Cancel or restart a pending sign-up</summary>
            <form class="mt-4 grid gap-3" method="post" action="{{ route('recovery.cancelActivation') }}">
                @csrf
                <label>Requested email<input class="{{ $input }}" type="email" required name="email"></label>
                <label>Sign-up password<input class="{{ $input }}" type="password" required name="password"></label>
                <label>Date of birth<input class="{{ $input }}" type="date" required name="birth_date"></label>
                <label>Reason<input class="{{ $input }}" name="reason" maxlength="500" required></label>
                <button class="{{ $button }}" name="action" value="restart">Cancel and restart sign-up</button>
                <button class="min-h-11 text-blue-800 underline" name="action" value="cancel">Cancel request only</button>
            </form>
        </details>
    @endif
</main>
@endsection
