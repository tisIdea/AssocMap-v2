{{-- Shows the selected privacy or terms page. --}}
@extends('layouts.public')

@section('title', ($policy === 'privacy' ? 'Privacy Notice' : 'Terms of Use').' · AssocMap')

@section('content')
<div class="public-policy-page bg-[#f4f6fa] px-5 py-12 sm:px-8 sm:py-16">
    <div class="mx-auto max-w-4xl">
        <a href="{{ route('home') }}" class="text-sm font-semibold text-[#125db2]">Back to home</a>
        <header class="mt-7 max-w-3xl">
            <span class="text-xs font-bold uppercase tracking-widest text-[#125db2]">AssocMap · Legal information</span>
            <h1 class="mt-3 text-3xl font-bold text-[#00274e] sm:text-4xl">{{ $policy === 'privacy' ? 'Privacy Notice' : 'Terms of Use' }}</h1>
            <p class="mt-4 text-base leading-7">{{ $policy === 'privacy' ? 'Learn how information for membership applications is intended to be handled and what your privacy rights are.' : 'Understand the guidelines for using the membership application.' }}</p>
        </header>
        <article class="mt-8 overflow-hidden rounded-xl border border-[#dce3ef] bg-white shadow-sm">
            <div class="application-notice-header">
                <span class="text-sm font-semibold text-[#00274e]">Choose a language</span>
                <div class="application-notice-languages" aria-label="Page language">
                    <button type="button" data-policy-language="en" aria-pressed="true">English</button>
                    <button type="button" data-policy-language="ceb" aria-pressed="false">Bisaya</button>
                </div>
            </div>
            <div class="application-notice-content" data-policy-content="en">
                @include('public.policy.'.$policy.'-en')
            </div>
            <div class="application-notice-content" data-policy-content="ceb" lang="ceb" hidden>
                @include('public.policy.'.$policy.'-ceb')
            </div>
        </article>
        <p class="mt-6 text-sm">{{ $policy === 'privacy' ? 'Also read our' : 'Learn more in our' }}
            <a class="font-semibold text-[#125db2] underline" href="{{ $policy === 'privacy' ? route('public.terms') : route('public.privacy') }}">{{ $policy === 'privacy' ? 'Terms of Use' : 'Privacy Notice' }}</a>.
        </p>
    </div>
</div>
<script src="{{ asset('js/public-policy.js') }}" defer></script>
@endsection
