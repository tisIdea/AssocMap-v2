@extends('layouts.admin')
@section('title', 'Membership claims')
@section('content')
    <x-admin.page-header title="Membership claims" />
    <x-admin.feedback />
    @if ($claims->total() || in_array($state, ['needs-review', 'awaiting-confirmation'], true))
    <div class="workspace-card admin-record-panel">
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
                        <p class="admin-record-note">{{ $claim->association_name }}</p></div>
                    <div>
                        <x-admin.status :active="$claim->approved_by !== null">{{ $claim->approved_by ? 'Awaiting mailbox confirmation' : 'Awaiting review' }}</x-admin.status>
                        <p class="admin-record-note">{{ $claim->review_reason }}</p>
                    </div>
                </li>
            @empty
                <li class="admin-record-empty">No membership claims match this state.</li>
            @endforelse
        </ul>
        <x-admin.record-pagination :records="$claims" label="Membership claim pages" />
    </div>
    @endif
@endsection
