@extends('layouts.public')

@section('title', 'Track Your Application Â· AssocMap')
@push('styles') @vite('resources/css/membership-flow.css') @endpush

@section('content')
<div class="membership-discovery">
    <x-membership-hero title="Track your application" eyebrow="Membership application" description="Enter the complete tracking number from your receipt." />
</div>
<div class="min-h-dvh bg-[#f4f6fa] px-4 py-5 sm:px-6 sm:py-6">
    <div class="mx-auto max-w-[920px]">
        <div data-tracking-entry class="mx-auto max-w-xl">
            <a href="{{ route('public.application') }}" class="inline-flex min-h-11 items-center gap-2 text-sm font-semibold text-[#125db2] hover:text-[#00274e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M10.5 19.5 3 12m0 0 7.5-7.5M3 12h18"/></svg>Back to application</a>
            <form data-tracking-form data-url="{{ route('public.application.tracking.lookup') }}" class="mt-4 space-y-3 rounded-xl border border-[#dce3ef] bg-white p-4 shadow-sm sm:p-5">
                @csrf
                <label class="block text-xs font-semibold text-[#00274e]">
                    Tracking number
                    <input name="tracking_number" required maxlength="100" autocomplete="off" placeholder="Enter your complete tracking number" class="mt-1 block min-h-11 w-full rounded-lg border border-slate-300 px-3 !text-xs font-normal uppercase focus:border-[#125db2] focus:outline-2 focus:outline-[#125db2]">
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
                <div class="flex flex-col justify-between gap-4 border-b border-slate-200 pb-5 sm:flex-row sm:items-center"><div class="min-w-0"><p class="text-xs font-bold uppercase tracking-widest text-[#125db2]">Application record</p><h1 id="tracking-summary-heading" data-tracking-association tabindex="-1" class="mt-2 break-words text-2xl font-bold text-[#00274e]"></h1></div><span class="inline-flex w-fit shrink-0 items-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-4 py-2 text-sm font-semibold text-[#0f3d6e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-4 w-4 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"/></svg><span data-tracking-status></span></span></div>
                <dl class="mt-5 grid gap-4 sm:grid-cols-2"><div><dt class="text-xs font-semibold text-slate-600">Tracking number</dt><dd data-tracking-number class="mt-1 break-all font-mono text-sm font-semibold text-[#00274e]"></dd></div><div><dt class="text-xs font-semibold text-slate-600">Date and time submitted</dt><dd data-tracking-submitted class="mt-1 text-sm text-slate-800"></dd></div></dl>
            </section>
                        <section data-qr-tracking data-meetings-url="{{ route('public.tracking.meetings') }}" data-issue-url="{{ route('public.tracking.qr') }}" data-reset-url="{{ route('public.tracking.reset') }}" class="rounded-xl border border-[#dce3ef] bg-white p-4 space-y-3">
                <h2 class="text-lg font-semibold text-[#00274e]">Meeting attendance</h2>
                <p data-progress class="text-sm"></p>
                <button type="button" data-refresh class="text-sm font-semibold text-blue-700 underline min-h-11">Refresh meeting information</button>
                <ul data-meetings class="divide-y divide-slate-200"></ul>
                <div data-display hidden class="space-y-2">
                    <p data-title class="font-semibold"></p>
                    <canvas data-qr aria-label="Personal attendance QR code" class="mx-auto max-w-full"></canvas>
                    <p data-countdown class="text-center text-sm"></p>
                    <button type="button" data-stop class="text-sm underline">Close QR</button>
                </div>
                <p data-status role="status" aria-live="polite" class="text-sm"></p>
            </section>
<div class="grid items-start gap-6 lg:grid-cols-12">
                <section aria-labelledby="tracking-timeline-heading" class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm lg:col-span-5">
                    <div class="flex items-center gap-3 border-b border-slate-200 pb-4"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M3.75 12h16.5m-16.5 3.75h16.5M3.75 19.5h16.5M5.625 4.5h12.75a1.875 1.875 0 0 1 0 3.75H5.625a1.875 1.875 0 0 1 0-3.75Z"/></svg><h2 id="tracking-timeline-heading" class="text-lg font-bold text-[#00274e]">Application timeline</h2></div>
                    <ol data-tracking-timeline class="mt-5 space-y-5"></ol>
                    <div data-tracking-claim hidden class="mt-5 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm text-[#0f3d6e]">
                        <p data-tracking-claim-status></p>
                        <a data-tracking-claim-link href="{{ route('account.signup') }}" class="mt-2 inline-flex min-h-11 items-center font-semibold text-[#125db2] underline">Claim your membership account</a>
                    </div>
                    <div class="mt-5 flex items-start gap-3 rounded-lg border border-blue-100 bg-blue-50 p-4 text-sm leading-6 text-[#0f3d6e]"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="mt-0.5 h-5 w-5 shrink-0" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M11.25 11.25 12 11v5.25m9-4.25a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9-3.75h.008v.008H12V8.25Z"/></svg><span>Membership approval and SAAD assistance are subject to separate assessments.</span></div>
                </section>
                <div class="space-y-4 lg:col-span-7">
                    @foreach ([['personal', 'Personal and ID information', 'M15 9h3.75M15 12h3.75M15 15h3.75M4.5 19.5h15a2.25 2.25 0 0 0 2.25-2.25V6.75A2.25 2.25 0 0 0 19.5 4.5h-15a2.25 2.25 0 0 0-2.25 2.25v10.5a2.25 2.25 0 0 0 2.25 2.25Zm6-10.125a1.875 1.875 0 1 1-3.75 0 1.875 1.875 0 0 1 3.75 0Z'], ['contact', 'Contact information and address', 'M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0ZM19.5 10.5c0 7.142-7.5 11.25-7.5 11.25S4.5 17.642 4.5 10.5a7.5 7.5 0 1 1 15 0Z'], ['livelihood', 'Livelihood and registrations', 'M20.25 14.15v4.25c0 1.094-.787 2.036-1.872 2.18-2.087.277-4.216.42-6.378.42s-4.291-.143-6.378-.42c-1.085-.144-1.872-1.086-1.872-2.18v-4.25M8.25 6V5.25A2.25 2.25 0 0 1 10.5 3h3a2.25 2.25 0 0 1 2.25 2.25V6M3 12a25 25 0 0 0 18 0V8.706a2.175 2.175 0 0 0-1.837-2.175 48 48 0 0 0-14.326 0A2.175 2.175 0 0 0 3 8.706V12Z']] as [$key, $heading, $icon])
                    <section class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm" aria-labelledby="tracking-{{ $key }}-heading"><div class="flex items-center gap-3 border-b border-slate-200 pb-4"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="{{ $icon }}"/></svg><h2 id="tracking-{{ $key }}-heading" class="text-lg font-bold text-[#00274e]">{{ $heading }}</h2></div><dl data-tracking-group="{{ $key }}" class="mt-5 grid gap-4 sm:grid-cols-2"></dl></section>
                    @endforeach
                    <section class="rounded-xl border border-[#dce3ef] bg-white p-6 shadow-sm" aria-labelledby="tracking-documents-heading"><div class="flex items-center gap-3 border-b border-slate-200 pb-4"><svg fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="h-5 w-5 shrink-0 text-[#125db2]" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m5.698-9.941-7.81 7.81a1.5 1.5 0 0 0 2.112 2.13"/></svg><h2 id="tracking-documents-heading" class="text-lg font-bold text-[#00274e]">Supporting documents and privacy</h2></div><ul data-tracking-documents class="mt-5 space-y-2 text-sm text-slate-700"></ul><dl class="mt-5 border-t border-slate-200 pt-4"><dt class="text-xs font-semibold text-slate-600">Privacy notice acknowledged</dt><dd data-tracking-privacy class="mt-1 text-sm text-slate-800"></dd></dl></section>
                </div>
            </div>
        </section>
    </div>
</div>
@if (config('app.env') === 'local')<script src="{{ asset('js/development-application-preview.js') }}" defer></script>@endif
<script src="{{ asset('js/membership-tracking.js') }}" defer></script>
@vite('resources/js/qr-tracking.js')
@endsection
