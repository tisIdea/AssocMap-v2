@extends('layouts.admin')
@section('title', 'Association Account Requests')
@section('content')
    <x-admin.page-header title="Association Account Requests" />
    <x-admin.feedback />
    @if ($pendingActivations->total())
        <section class="workspace-card admin-record-panel" aria-labelledby="pending-activation-heading">
            <h2 id="pending-activation-heading">Account approvals</h2>
            <ul class="admin-record-list" role="list">
                @foreach ($pendingActivations as $activation)
                    <li class="admin-record-row">
                        <div>
                            <p>{{ $activation->first_name }} {{ $activation->last_name }} &middot; {{ $activation->association_name }}</p>
                            <p class="admin-record-note">Account approval</p>
                            @if ($activation->stage === 'manual')
                                <p>Requested email: {{ $activation->email }}</p>
                                <p>Confirm the identity and requested email with the association before approving.</p>
                            @else
                                <p>{{ \App\Services\AccountAudit::maskEmail($activation->email) }}</p>
                            @endif
                        </div>
                        <form method="POST" action="{{ route('admin.claims.activations.approve', $activation->id) }}">
                            @csrf
                            <button class="workspace-button" type="submit">Approve sign-up</button>
                        </form>
                        <form method="POST" action="{{ route('admin.claims.activations.reject', $activation->id) }}">
                            @csrf
                            <button class="workspace-button" type="submit">Reject sign-up</button>
                        </form>
                    </li>
                @endforeach
            </ul>
            <x-admin.record-pagination :records="$pendingActivations" label="Account approval pages" />
        </section>
    @endif
    @if ($claims->total() || in_array($state, ['needs-review', 'awaiting-confirmation'], true))
    <section class="workspace-card admin-record-panel" aria-labelledby="claim-review-heading">
        <h2 id="claim-review-heading">Claim reviews</h2>
        <form class="admin-inline-form" method="GET" action="{{ route('admin.claims.index') }}">
            <div class="admin-field">
                <label for="state">Claim state</label>
                <select name="state" id="state">
                    <option value="">All open claims</option>
                    <option value="needs-review" @selected($state === 'needs-review')>Awaiting review</option>
                    <option value="awaiting-confirmation" @selected($state === 'awaiting-confirmation')>Awaiting mailbox confirmation</option>
                </select>
            </div>
            <button class="workspace-button" type="submit">Apply filter</button>
        </form>
        <ul class="admin-record-list admin-monitoring-list" role="list">
            @forelse ($claims as $claim)
                <li class="admin-record-row">
                    <div><a class="admin-record-name" href="{{ route('admin.claims.review', $claim->id) }}">{{ $claim->full_name }}</a>
                        <p class="admin-record-note">{{ $claim->association_name }} &middot; Claim review</p></div>
                    <div>
                        <x-admin.status :active="$claim->approved_by !== null">{{ $claim->approved_by ? 'Awaiting mailbox confirmation' : 'Awaiting review' }}</x-admin.status>
                        <p class="admin-record-note">{{ $claim->review_reason }}</p>
                    </div>
                </li>
            @empty
                <li class="admin-record-empty">No association account claims match this state.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$claims" label="Association account claim pages" />
    </section>
    @endif
@endsection
