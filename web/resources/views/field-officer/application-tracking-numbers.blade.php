@extends('layouts.field-officer')
@section('title', 'Application tracking numbers')
@push('styles') @vite('resources/css/membership-flow.css') @endpush
@section('content')
    <div class="membership-workspace mx-auto w-full max-w-xl break-words">
        <x-membership-hero title="Tracking numbers" :description="$name">
            <a href="{{ route('membership-applications.review', $application) }}">Back to application</a>
        </x-membership-hero>
        <section class="workspace-card admin-record-panel" aria-label="Tracking number history">
            <p class="text-sm text-slate-600">Application reference: {{ $reference }}</p>
            @forelse ($history as $receipt)
                <div class="mt-4 border-t border-slate-200 pt-4">
                    <h2 class="!text-base">{{ $loop->first ? 'Current tracking number' : 'Replaced · No longer valid' }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $receipt['original'] ? 'Original' : 'Replacement' }} issued {{ \Illuminate\Support\Carbon::parse($receipt['issued_at'])->tz('Asia/Manila')->format('M j, Y, g:i A') }} (Philippine time)</p>
                    <code class="mt-2 block select-all break-all text-sm font-semibold">{{ $receipt['number'] }}</code>
                    @if ($loop->first)
                        <p class="mt-2 text-sm">Use this complete number on Track Application. Keep it private.</p>
                    @endif
                    @if ($loop->last && ! $receipt['original'])
                        <p class="mt-4 text-sm">The original number and any earlier replacements are unavailable.</p>
                    @endif
                </div>
            @empty
                <h2 class="mt-4 !text-base">Full tracking number unavailable</h2>
                <p class="mt-2 text-sm">Ask the applicant to check their saved receipt. If they lost it, they can verify their email in Manage application and replace the number. A replacement invalidates the previous number.</p>
            @endforelse
        </section>
    </div>
@endsection
