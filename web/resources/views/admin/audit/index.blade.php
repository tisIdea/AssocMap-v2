@extends('layouts.admin')

@section('title', 'Audit Log')

@push('styles')
    @vite('resources/css/admin/audit.css')
@endpush
@push('scripts')
    @vite('resources/js/audit-panel.js')
@endpush

@section('content')
    <header class="dashboard-heading">
        <div><h1>Audit Log</h1><p>Newly recorded activity appears here. Earlier project and account history is not yet included.</p><p>Earlier events committed late may appear while navigating. Refresh activity to start a new view.</p></div>
    </header>
    <section class="workspace-card admin-record-panel" aria-labelledby="audit-heading">
        @if ($errors->any())
            <div role="alert" class="text-red-800"><p>Could not complete the request.</p><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        @endif
        <nav aria-label="Audit categories" class="audit-tabs">
            @foreach (['' => 'All Activity', 'accounts_access' => 'Accounts and Access', 'associations' => 'Associations', 'projects' => 'Projects', 'operations' => 'Operations'] as $value => $label)
                {{-- Changing categories keeps the selected filters and starts a fresh traversal. --}}
                @php($tabFilters = array_filter(array_diff_key($filters, array_flip(['category', 'cursor'])), fn ($filter) => $filter !== null && $filter !== ''))
                <a class="audit-tab" href="{{ route('admin.audit-logs.index', $value === '' ? $tabFilters : $tabFilters + ['category' => $value]) }}" @if (($filters['category'] ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="flex flex-wrap items-end gap-3 py-4">
            @if (!empty($filters['category'])) <input type="hidden" name="category" value="{{ $filters['category'] }}"> @endif
            {{-- The cutoff remains fixed until the administrator explicitly refreshes the list. --}}
            <input type="hidden" name="anchor_at" value="{{ $filters['anchor_at'] }}">
            <input type="hidden" name="anchor_id" value="{{ $filters['anchor_id'] }}">
            <label>Event <input name="event" value="{{ $filters['event'] ?? '' }}" maxlength="100"></label>
            <label>Actor ID <input name="actor_id" value="{{ $filters['actor_id'] ?? '' }}" maxlength="64"></label>
            <label>From <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>To <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <label>Outcome <select name="outcome"><option value="">All</option>@foreach (['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied'] as $key => $label)<option value="{{ $key }}" @selected(($filters['outcome'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="workspace-button" type="submit">Apply filters</button>
            <a href="{{ route('admin.audit-logs.index', array_intersect_key($filters, array_flip(['anchor_at', 'anchor_id']))) }}">Reset filters</a>
            <a href="{{ route('admin.audit-logs.index') }}">Refresh activity</a>
        </form>
        <h2 id="audit-heading">Activity</h2>
        @if ($entries->isEmpty())
            <p class="admin-record-empty">{{ count(array_filter(array_diff_key($filters, array_flip(['anchor_at', 'anchor_id', 'cursor'])), fn ($value) => $value !== null && $value !== '')) ? 'No activity matches these filters.' : 'No audit activity has been recorded yet.' }}</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($entries as $entry)
                    <li class="admin-record-row">
                        <span>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('d M Y, g:i:s A') }}</span>
                        <span>{{ $entry->actor_name ?: 'System or unknown' }} <small>{{ $entry->actor_role }}</small></span>
                        <strong>{{ $entry->event }}</strong><span>{{ $entry->subject_label ?: ($entry->subject_type ?: 'Not recorded') }} {{ $entry->subject_id }}</span>
                        <span>{{ ucfirst($entry->outcome) }}</span>
                        <a data-audit-detail href="{{ route('admin.audit-logs.show', ['id' => $entry->id] + $filters) }}">View details</a>
                    </li>
                @endforeach
            </ul>
        @endif
        <nav aria-label="Audit log pages">
            @if ($entries->previousPageUrl()) <a href="{{ $entries->previousPageUrl() }}" rel="prev">Previous</a> @endif
            @if ($entries->nextPageUrl()) <a href="{{ $entries->nextPageUrl() }}" rel="next">Next</a> @endif
        </nav>
        <p><a class="workspace-button" href="{{ route('admin.audit-logs.export', array_diff_key($filters, array_flip(['cursor']))) }}">Export filtered CSV</a></p>
    </section>
    <dialog class="audit-dialog" aria-labelledby="audit-detail-title">
        <header><h2 id="audit-detail-title">Audit details</h2><button type="button" data-audit-close>Close</button></header>
        <div data-audit-content role="status" aria-live="polite"></div>
    </dialog>
@endsection
