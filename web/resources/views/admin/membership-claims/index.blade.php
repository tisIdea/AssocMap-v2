@extends('layouts.admin')
@section('title', 'Membership claims')
@section('content')
    <h1>Membership claims</h1>
    @if (session('status')) <p class="workspace-notice" role="status">{{ session('status') }}</p> @endif
    <div class="workspace-card admin-record-panel">
        @forelse ($claims as $claim)
            <div class="admin-record-row">
                <a href="{{ route('admin.claims.review', $claim->id) }}">{{ $claim->full_name }}</a>
                <div>{{ $claim->association_name }} &middot; {{ $claim->review_reason }} @if ($claim->approved_by) &middot; Awaiting mailbox confirmation @endif</div>
            </div>
        @empty
            <p>No membership claims awaiting review or verification.</p>
        @endforelse
        <x-admin.record-pagination :records="$claims" label="Membership claim pages" />
    </div>
@endsection
