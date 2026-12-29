@extends('layouts.admin')

@section('title', 'Audit details')

@section('content')
    <section class="workspace-card admin-record-panel">
        <h1>Audit details</h1>
        <p><a href="{{ route('admin.workspace.audit-log', $filters) }}">Back to audit log</a></p>
        <dl>
            <dt>Event</dt><dd>{{ $entry->action }}</dd>
            <dt>Outcome</dt><dd>{{ ucfirst($entry->outcome) }}</dd>
            <dt>When</dt><dd>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('d M Y, g:i:s A') }}</dd>
            <dt>Actor</dt><dd>{{ $entry->actor_name ?: 'System or unknown' }} ({{ $entry->actor_role ?: 'Not recorded' }})</dd>
            <dt>Record</dt><dd>{{ $entry->subject_type ?: 'Not recorded' }} {{ $entry->subject_id }}</dd>
        </dl>
        <h2>Changes</h2>
        @php($before = $entry->old_values)
        @php($after = $entry->new_values)
        @forelse (array_unique(array_merge(array_keys($before), array_keys($after))) as $field)
            <p><strong>{{ str_replace('_', ' ', ucfirst($field)) }}</strong> — {{ is_scalar($before[$field] ?? null) ? (is_bool($before[$field]) ? ($before[$field] ? 'Yes' : 'No') : $before[$field]) : 'Not recorded' }} → {{ is_scalar($after[$field] ?? null) ? (is_bool($after[$field]) ? ($after[$field] ? 'Yes' : 'No') : $after[$field]) : 'Not recorded' }}</p>
        @empty
            <p>No field changes recorded.</p>
        @endforelse
        @if($entry->effective_on)<p>Effective date {{ $entry->effective_on }}</p>@endif
    </section>
@endsection
