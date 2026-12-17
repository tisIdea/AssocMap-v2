@extends('layouts.member')
@section('title', 'My memberships')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace mx-auto max-w-[1040px]">
    <x-membership-hero title="My memberships" eyebrow="Member workspace">
        <a href="{{ route('account.signup') }}">Claim another membership</a>
    </x-membership-hero>
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    <div class="grid gap-6 md:grid-cols-2">
        @forelse ($memberships as $membership)
            <article class="workspace-card admin-record-panel">
                <p class="text-sm font-semibold uppercase tracking-wide text-blue-700">Current membership</p>
                <h2>{{ $membership->association->name }}</h2>
                <p>Joined {{ $membership->joined_on?->format('F j, Y') ?? 'date unavailable' }}</p>
                <p><a class="workspace-button" href="{{ route('member.associations.show', $membership->association_id) }}">Open association workspace</a></p>
            </article>
        @empty
            <p class="workspace-card admin-record-panel">No current memberships are linked to your account.</p>
        @endforelse
    </div>
    <p class="rounded-xl border border-blue-100 bg-[#ebf2fc] p-4 text-sm text-[#00274e]">Association membership is separate from SAAD livelihood assistance eligibility.</p>
    </div>
@endsection
