@extends('layouts.admin')
@section('title', 'Project history')
@section('content')
    <section class="workspace-card admin-record-panel">
        <h1>{{ $record->project_name }} — History</h1>
        <p>Newly recorded project and related record events appear here. Earlier history and events for records that no longer exist are not yet included.</p>
        <nav aria-label="Project pages"><a href="{{ route('admin.projects.show', $record) }}">Details</a> <span aria-current="page">History</span></nav>
        @forelse ($entries as $entry)
            <p>{{ \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila')->format('d M Y, g:i:s A') }} — {{ $entry->actor_name ?: 'System or unknown' }} ({{ $entry->actor_role ?: 'Not recorded' }}) — {{ $entry->event }} — {{ ucfirst($entry->outcome) }}</p>
            {{-- Show only the allowlisted lifecycle status; omit arbitrary historical payloads. --}}
            @php($before = json_decode($entry->old_values ?? '{}', true) ?: [])
            @php($after = json_decode($entry->new_values ?? '{}', true) ?: [])
            @if (isset($before['status']) || isset($after['status']))
                <p>Status: {{ is_string($before['status'] ?? null) ? $before['status'] : 'Not recorded' }} → {{ is_string($after['status'] ?? null) ? $after['status'] : 'Not recorded' }}</p>
            @endif
        @empty
            <p>No project history has been recorded yet.</p>
        @endforelse
        {{ $entries->links() }}
    </section>
@endsection
