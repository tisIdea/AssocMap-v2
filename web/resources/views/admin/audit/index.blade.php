@extends('layouts.admin')

@section('title', 'Audit Log')

@section('content')
    <header class="dashboard-heading">
        <div><h1>Audit Log</h1><p>Newly recorded activity appears here. Earlier project and account history is not yet included.</p></div>
    </header>
    <section class="workspace-card admin-record-panel" aria-labelledby="audit-heading">
        <nav aria-label="Audit categories" class="flex flex-wrap gap-2 border-b border-slate-200 pb-3">
            @foreach (['' => 'All Activity', 'accounts_access' => 'Accounts and Access', 'associations' => 'Associations', 'projects' => 'Projects', 'operations' => 'Operations'] as $value => $label)
                <a class="workspace-button" href="{{ route('admin.audit-logs.index', array_filter(['category' => $value])) }}" @if (($filters['category'] ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
            @endforeach
        </nav>
        <form method="GET" action="{{ route('admin.audit-logs.index') }}" class="flex flex-wrap items-end gap-3 py-4">
            @if (!empty($filters['category'])) <input type="hidden" name="category" value="{{ $filters['category'] }}"> @endif
            <label>Event <input name="event" value="{{ $filters['event'] ?? '' }}" maxlength="100"></label>
            <label>Actor ID <input name="actor_id" value="{{ $filters['actor_id'] ?? '' }}" maxlength="64"></label>
            <label>From <input type="date" name="from" value="{{ $filters['from'] ?? '' }}"></label>
            <label>To <input type="date" name="to" value="{{ $filters['to'] ?? '' }}"></label>
            <label>Outcome <select name="outcome"><option value="">All</option>@foreach (['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied'] as $key => $label)<option value="{{ $key }}" @selected(($filters['outcome'] ?? '') === $key)>{{ $label }}</option>@endforeach</select></label>
            <button class="workspace-button" type="submit">Apply filters</button>
            <a href="{{ route('admin.audit-logs.index') }}">Reset</a>
        </form>
        <h2 id="audit-heading">Activity</h2>
        @if ($entries->isEmpty())
            <p class="admin-record-empty">{{ count(array_filter(array_diff_key($filters, array_flip(['before_id', 'page'])), fn ($value) => $value !== null && $value !== '')) ? 'No activity matches these filters.' : 'No audit activity has been recorded yet.' }}</p>
        @else
            <ul class="admin-record-list" role="list">
                @foreach ($entries as $entry)
                    <li class="admin-record-row">
                        <span>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('d M Y, g:i:s A') }}</span>
                        <span>{{ $entry->actor_name ?: 'System or unknown' }} <small>{{ $entry->actor_role }}</small></span>
                        <strong>{{ $entry->event }}</strong><span>{{ $entry->subject_label ?: ($entry->subject_type ?: 'Not recorded') }} {{ $entry->subject_id }}</span>
                        <span>{{ ucfirst($entry->outcome) }}</span>
                        <a href="{{ route('admin.audit-logs.show', ['id' => $entry->id] + $filters) }}">View details</a>
                    </li>
                @endforeach
            </ul>
        @endif
        <x-admin.record-pagination :records="$entries" label="Audit log pages" />
        <p>CSV export is not available yet.</p>
    </section>
@endsection
