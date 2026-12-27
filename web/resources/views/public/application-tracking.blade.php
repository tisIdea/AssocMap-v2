@extends('layouts.public')

@section('title', 'Track Your Application · AssocMap')
@push('styles') @vite('resources/css/membership-flow.css') @endpush

@section('content')
<div class="membership-discovery">
    <x-membership-hero title="Track your application" description="Enter the complete tracking number from your receipt." />
</div>
<div class="min-h-dvh bg-[#f4f6fa] px-4 py-5 sm:px-6 sm:py-6">
    <div class="mx-auto max-w-[920px]">
        <div data-tracking-entry class="mx-auto max-w-xl">
            <a href="{{ route('public.application') }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-[#125db2] hover:text-[#00274e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/></svg>Back to application</a>
            @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
            @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
            <a class="block py-3 font-semibold text-blue-800 underline" href="{{ route('applicant.show') }}">Manage application or replace a lost receipt</a>
            @include('auth.returning-member',['assisted'=>false])
            <form data-tracking-form @auth('web') data-signed-in="true" @endauth method="post" action="{{ route('public.application.tracking.lookup') }}" class="mt-4 space-y-3 rounded-xl border border-[#dce3ef] bg-white p-4 shadow-sm sm:p-5">
                @csrf
                <label class="block text-xs font-semibold text-[#00274e]">
                    Tracking number
                    <input type="password" name="tracking_number" spellcheck="false" required maxlength="100" autocomplete="off" placeholder="Enter your complete tracking number" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 !text-xs font-normal uppercase focus:border-[#125db2] focus:outline-2 focus:outline-[#125db2]">
                </label>
                <button type="submit" class="inline-flex min-h-11 w-full items-center justify-center gap-1.5 rounded-lg bg-[#125db2] px-4 !text-xs font-semibold !text-white hover:bg-[#0f4d92]">
                    <x-icon name="magnifying-glass" stroke-width="1.5" class="size-4" /> Find application
                </button>
                <p data-tracking-message role="status" aria-live="polite" class="text-xs leading-4 text-red-700"></p>
            </form>
            <p class="mt-4 flex items-start gap-2 text-xs leading-5 text-slate-600"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-4 w-4 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M16.5 10.5V6.75a4.5 4.5 0 1 0-9 0v3.75m-.75 0h10.5A2.25 2.25 0 0 1 19.5 12.75v6A2.25 2.25 0 0 1 17.25 21H6.75a2.25 2.25 0 0 1-2.25-2.25v-6A2.25 2.25 0 0 1 6.75 10.5Z"/></svg>Keep your complete tracking number private.</p>
        </div>
        <section data-tracking-result hidden aria-live="polite" class="space-y-6">
            <button type="button" data-tracking-reset class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-[#125db2] hover:text-[#00274e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/></svg>Check another application</button>
            <section aria-labelledby="tracking-summary-heading" class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm sm:p-8">
                <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-center"><div class="min-w-0"><p class="text-xs font-bold uppercase tracking-widest text-[#125db2]">Application record</p><h1 id="tracking-summary-heading" data-tracking-association tabindex="-1" class="mt-2 break-words text-2xl font-bold text-[#00274e]"></h1></div><span data-tracking-status></span></div>
                <dl class="mt-5 grid gap-4 sm:grid-cols-2">
                    <div><dt class="text-xs font-semibold text-slate-600">Date and time submitted</dt><dd data-tracking-submitted class="mt-1 text-sm text-slate-800"></dd></div>
                    <div><dt class="text-xs font-semibold text-slate-600">Field Officer verification</dt><dd data-tracking-verification class="mt-1 text-sm text-slate-800"></dd></div>
                </dl>
                <div class="mt-5 border-t border-slate-200 pt-4 text-sm leading-6">
                    <h2 class="font-bold text-[#00274e]">What to do next</h2>
                    <p data-tracking-next class="mt-1"></p>
                </div>
            </section>
            <div class="grid items-start gap-6 lg:grid-cols-12">
                <section aria-labelledby="tracking-timeline-heading" class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm lg:col-span-5">
                    <div class="flex items-center gap-3 border-b border-slate-200 pb-4"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z"/></svg><h2 id="tracking-timeline-heading" class="text-lg font-bold text-[#00274e]">Application timeline</h2></div>
                    <ol data-tracking-timeline class="mt-5 space-y-5"></ol>
                    <div class="mt-5 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-[#0f3d6e]">
                        <h2 class="font-bold">Account access</h2>
                        <p data-tracking-claim-status class="mt-1"></p>
                        <a hidden data-tracking-login href="{{ route('account.login') }}" class="mt-2 inline-flex min-h-11 items-center font-semibold text-[#125db2] underline">Sign in</a>
                        <div class="flex flex-wrap gap-x-5">
                            <a hidden data-tracking-claim-link href="{{ route('account.signup') }}" class="mt-2 inline-flex min-h-11 items-center font-semibold text-[#125db2] underline">Claim your membership account</a>
                            <a hidden data-tracking-existing href="{{ auth('web')->check() ? route('account.signup') : route('account.login', ['link_membership' => 1]) }}" class="mt-2 inline-flex min-h-11 items-center font-semibold text-[#125db2] underline">Link an existing account</a>
                        </div>
                    </div>
                    <div class="mt-5 flex items-start gap-3 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-[#0f3d6e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25 12 11v5.25m9-4.25a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg><span>Membership approval and SAAD assistance are subject to separate assessments.</span></div>
                </section>
                <div class="space-y-4 lg:col-span-7">
                    <section class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm" aria-labelledby="attendance-heading">
                        <div class="flex items-center justify-between gap-3">
                            <h2 id="attendance-heading" class="text-lg font-bold text-[#00274e]">Qualifying attendance</h2>
                            <span data-tracking-count class="font-bold text-[#125db2]"></span>
                        </div>
                        <progress data-tracking-progress aria-label="Consecutive qualifying meetings attended" max="3" value="0" class="mt-3 h-2 w-full accent-[#125db2]"></progress>
                        <p data-tracking-rule class="mt-2 text-sm leading-6 text-slate-600"></p>
                        <div data-tracking-schedule class="mt-5 border-t border-slate-200 pt-4">
                            <h3 class="font-bold text-[#00274e]">Upcoming meetings</h3>
                            <p class="mt-1 text-xs text-slate-600">Up to five upcoming qualifying meetings</p>
                            <ul data-tracking-upcoming class="mt-2 divide-y divide-slate-200 text-sm"></ul>
                        </div>
                        <div data-tracking-records class="mt-5 border-t border-slate-200 pt-4">
                            <h3 class="font-bold text-[#00274e]">Recent attendance</h3>
                            <p class="mt-1 text-xs text-slate-600">Last ten qualifying meetings, newest first</p>
                            <ul data-tracking-history class="mt-2 divide-y divide-slate-200 text-sm"></ul>
                        </div>
                    </section>
                </div>
            </div>
        </section>
    </div>
</div>
@if (config('app.env') === 'local')<script src="{{ asset('js/development-application-preview.js') }}" defer></script>@endif
<script src="{{ asset('js/membership-tracking.js') }}" defer></script>
@endsection
