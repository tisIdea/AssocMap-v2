@extends('layouts.admin')

@section('title', 'Audit details')
@section('workspace-current-route', 'admin.workspace.audit-log')

@push('styles')
    @vite('resources/css/admin/audit.css')
@endpush

@section('content')
    <x-admin.page-header title="Audit details" :back="route('admin.workspace.audit-log', $filters)" back-label="Back to audit log" />
    <div class="workspace-card audit-detail-page">
        <article class="audit-detail" data-audit-entry>
            @php
                $when = \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila');
                $fields = array_unique(array_merge(array_keys($entry->old_values), array_keys($entry->new_values)));
                $display = static fn ($value) => match (true) {
                    is_bool($value) => $value ? 'Yes' : 'No',
                    is_scalar($value) => $value,
                    default => 'Not recorded',
                };
            @endphp
            <div class="audit-summary">
                <h2>{{ $entry->action }}</h2>
                <span class="audit-outcome" data-outcome="{{ $entry->outcome }}">{{ ucfirst($entry->outcome) }}</span>
            </div>
            <time datetime="{{ $when->toIso8601String() }}">{{ $when->format('M j, Y, g:i:s A') }} (Manila time)</time>
            <dl>
                <dt>Actor</dt>
                <dd>{{ $entry->actor_name ?: ($entry->actor_id ? 'Unnamed account' : 'System or unknown') }}</dd>
                <dt>Role</dt>
                <dd>{{ $entry->actor_role ? Str::headline($entry->actor_role) : 'Not recorded' }}</dd>
                <dt>Record</dt>
                <dd>{{ $entry->subject_type ? Str::headline($entry->subject_type) : 'Not recorded' }}</dd>
                @if ($entry->subject_id)
                    <dt>Record ID</dt>
                    <dd>{{ $entry->subject_id }}</dd>
                @endif
                @if ($entry->effective_on)
                    <dt>Effective date</dt>
                    <dd>{{ $entry->effective_on }}</dd>
                @endif
            </dl>
            <h3>Changes</h3>
            @if ($fields)
                <table>
                    <thead>
                        <tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr>
                    </thead>
                    <tbody>
                        @foreach ($fields as $field)
                            <tr>
                                <th scope="row">{{ Str::headline($field) }}</th>
                                <td>{{ $display($entry->old_values[$field] ?? null) }}</td>
                                <td>{{ $display($entry->new_values[$field] ?? null) }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @else
                <p>No field changes recorded.</p>
            @endif
        </article>
    </div>
@endsection
