@extends('layouts.app')
@section('title', 'Reset your password')
@section('body-class', 'password-recovery-page')
@push('styles')
    @vite('resources/css/password-recovery.css')
@endpush
@section('content')
    <div class="recovery-shell">
        <header class="mx-auto flex w-full max-w-5xl items-center justify-between gap-4 px-5 py-5 sm:px-8">
            <a href="{{ route('home') }}" class="inline-flex items-center gap-2 font-bold text-[#00274e] no-underline" aria-label="AssocMap home">
                <x-assocmap-logo class="h-9 w-9 object-contain" />
                <span>AssocMap</span>
            </a>
            <a href="{{ route('account.login') }}" class="inline-flex min-h-11 items-center gap-1 text-sm font-semibold text-[#125db2] no-underline hover:underline">
                <x-icon name="back" class="h-4 w-4" /> Back to sign in
            </a>
        </header>
        <a class="mx-auto block max-w-lg p-4 text-blue-800 underline" href="{{ route('recovery.show') }}">Cannot access your email?</a>

        <div class="flex flex-1 items-center justify-center px-5 pb-16 pt-8">
            <section class="w-full max-w-sm" aria-labelledby="recovery-title">
                <p class="mb-2 text-xs font-bold uppercase tracking-wide text-[#125db2]">Account recovery</p>
                <h1 id="recovery-title" class="mb-2 text-2xl font-bold tracking-tight text-[#00274e]">Reset your password</h1>
                <p class="mb-6 text-sm leading-6 text-slate-600">Enter the email address linked to your AssocMap account and we will send you a link to choose a new password.</p>

                @if (session('status')) <p class="mb-4 rounded-lg bg-green-50 p-3 text-sm text-green-900" role="status">{{ session('status') }}</p> @endif
                @error('email') <p id="recovery-email-error" class="mb-4 rounded-lg bg-red-50 p-3 text-sm text-red-800" role="alert">{{ $message }}</p> @enderror

                <form method="POST" action="{{ route('account.password.request') }}">
                    @csrf
                    <label for="email" class="mb-2 block text-sm font-semibold text-[#00274e]">Account email <span aria-hidden="true" class="text-red-700">*</span><span class="sr-only"> (required)</span></label>
                    <div class="relative">
                        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-500" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="m3 7 9 6 9-6"/></svg>
                        <input id="email" name="email" type="email" autocomplete="email" maxlength="255" value="{{ is_string(old('email')) ? old('email') : '' }}" placeholder="name@assocmap.ph" class="min-h-11 w-full rounded-lg border border-slate-300 bg-[#edf3fa] py-2 pl-10 pr-3 text-sm text-[#00274e]" @error('email') aria-invalid="true" aria-describedby="recovery-email-error" @enderror required>
                    </div>
                    <button type="submit" class="mt-4 inline-flex min-h-11 w-full items-center justify-center gap-2 rounded-lg bg-[#00274e] px-4 py-2 text-sm font-bold text-white hover:bg-[#0b427b]">Send reset link <x-icon name="arrow" class="h-4 w-4" /></button>
                </form>
            </section>
        </div>
    </div>
@endsection
