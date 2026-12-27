@extends('layouts.admin')
@section('title', 'Association Account Requests')
@section('content')
    <x-admin.page-header class="request-heading" title="Association Account Requests" :count="$pending"
        description="Review account requests that require manual verification." />
    <x-admin.feedback />
    <div class="system-users account-requests">
        @if ($pending)
            <form class="workspace-card user-filters" action="{{ route('admin.claims.index') }}" role="search">
                <input name="q" type="search" maxlength="150" aria-label="Search by member name" placeholder="Search by member name" value="{{ $filters['q'] ?? '' }}">
                <select name="association" aria-label="Association">
                    <option value="">All associations</option>
                    @foreach ($associations as $association)
                        <option value="{{ $association->association_id }}" @selected(($filters['association'] ?? '') === $association->association_id)>{{ $association->association_name }}</option>
                    @endforeach
                </select>
                <select name="type" aria-label="Request type">
                    <option value="">All request types</option>
                    <option value="activation" @selected(($filters['type'] ?? '') === 'activation')>Account Activation</option>
                    <option value="claim" @selected(($filters['type'] ?? '') === 'claim')>Membership Claim</option>
                </select>
                <button class="workspace-button">Apply filters</button>
                <a class="workspace-button workspace-button-secondary" href="{{ route('admin.claims.index') }}">Reset filters</a>
            </form>
        @endif
        @if ($requests->isEmpty())
            <section class="workspace-card admin-record-panel">
                @if ($pending)
                    <h2>No matching requests</h2>
                    <p>Try a different member name or reset the filters.</p>
                @else
                    <h2>All caught up!</h2>
                    <p>There are no association account requests requiring your review.</p>
                @endif
            </section>
        @else
            <x-admin.record-table label="Pending account requests" class="user-table">
                <thead><tr>
                    <th scope="col">Member</th><th scope="col">Association</th><th scope="col">Request type</th>
                    <th scope="col">Reason for review</th><th scope="col">Date requested</th><th scope="col">Action</th>
                </tr></thead>
                <tbody>
                    @foreach ($requests as $item)
                        @php
                            $name = implode(' ', array_filter([$item->first_name, $item->middle_name, $item->last_name]));
                            $activation = $item->kind === 'activation';
                            $date = $item->requested_at ? \Illuminate\Support\Carbon::parse($item->requested_at)->timezone('Asia/Manila')->format('M j, Y') : 'Unavailable';
                        @endphp
                        <tr>
                            <th scope="row">{{ $name }}</th>
                            <td data-label="Association">{{ $item->association_name }}</td>
                            <td class="user-state"><x-admin.status :active="$activation">{{ $activation ? 'Account Activation' : 'Membership Claim' }}</x-admin.status></td>
                            <td data-label="Review reason">{{ $item->review_reason }}</td>
                            <td data-label="Requested">{{ $date }}</td>
                            <td>
                                @if ($activation)
                                    <button type="button" class="workspace-button workspace-button-secondary" data-user-open="activation-{{ $item->id }}" aria-label="Review activation for {{ $name }}">Review</button>
                                    @include('admin.membership-claims.activation')
                                @else
                                    <a class="workspace-button workspace-button-secondary" href="{{ route('admin.claims.review', ['claim' => $item->id] + $filters) }}" aria-label="Review claim for {{ $name }}">Review</a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
            <x-admin.record-pagination :records="$requests" label="Pending request pages" />
        @endif
    </div>
@include('auth.returning-member',['assisted'=>true])
@endsection
