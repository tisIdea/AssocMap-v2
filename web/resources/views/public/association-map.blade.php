@extends('layouts.public')
@section('title', 'Project map · '.$association->name)
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-discovery">
    <x-membership-hero :title="$association->name" eyebrow="Association project map"
        :description="$municipality->name.' · Published livelihood project sites'">
        <a href="{{ route('public.application.profile', [$municipality, $association]) }}">Back to association profile</a>
    </x-membership-hero>
    </div>
    <div class="min-h-dvh bg-[#f4f6fa] px-4 py-6 sm:px-6 sm:py-8">
        <section class="public-map-main mx-auto max-w-[1200px] rounded-xl border border-[#c3c6d0] bg-white p-6">
            <h2 class="text-[22px] font-semibold text-[#00274e]">Published project locations</h2>
            <p class="mb-4 text-sm">Select a site in the list to locate its pin.</p>
            <x-project-map label="Published association project sites" :feed="route('public.project-sites', ['association' => $association->id])" />
        </section>
    </div>
@endsection
