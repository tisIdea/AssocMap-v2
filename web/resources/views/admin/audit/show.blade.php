@extends('layouts.admin')
@section('title', 'Audit details')
@push('styles')
    @vite('resources/css/admin/audit.css')
@endpush

@section('content')
    {{-- The dialog and direct links share the list's event labels and record lookup. --}}
    @php
        $row = app(\App\Services\AuditLogQuery::class)->displayRows(collect([$entry]))[$entry->id];
        $when = \Illuminate\Support\Carbon::parse($row['datetime'])->timezone('Asia/Manila');
        $today = now('Asia/Manila');
        $relative = $when->isSameDay($today) ? 'Today, ' : ($when->isSameDay($today->subDay()) ? 'Yesterday, ' : '');
        $headline = match ($entry->outcome) {
            'denied' => 'Access denied',
            'failed' => 'Action failed',
            default => $row['action'].' successfully',
        };
        $record = $row['record'];
        if ($entry->subject_type === 'user' && (string) $entry->subject_id === (string) auth()->id()) {
            $record = 'Your account';
        }
        $summary = ['Who' => $row['user'], 'Role' => $row['role'], 'Record' => $record,
            'Result' => $row['action'].' · '.$row['outcome']];
        // Compare original scalar values so zero and false survive presentation.
        $before = json_decode($entry->old_values ?? '{}', true) ?: [];
        $after = json_decode($entry->new_values ?? '{}', true) ?: [];
        $changes = array_filter(array_keys($before + $after), fn ($key) => ($before[$key] ?? null) !== ($after[$key] ?? null));
        $display = static function ($value) {
            if (is_bool($value)) return $value ? 'Yes' : 'No';
            if (!is_scalar($value) || $value === '') return '—';
            return is_string($value) && str_contains($value, '_') ? \Illuminate\Support\Str::headline($value) : $value;
        };
    @endphp
    <section class="workspace-card">
        <a href="{{ route('admin.audit-logs.index', $filters) }}">Back to audit log</a>
        <article class="audit-entry" data-audit-entry>
            <h2>{{ $headline }}</h2>
            <div class="audit-when">
                <span class="audit-badge is-{{ $entry->outcome }}">{{ $row['outcome'] }}</span>
                <time datetime="{{ $row['datetime'] }}">{{ $relative.$when->format('d M Y, g:i:s A') }} PHT</time>
            </div>
            <dl class="audit-summary">
                @foreach ($summary as $label => $value)
                    @if (filled($value) && $value !== 'Not recorded')
                        <dt>{{ $label }}</dt><dd>{{ $value }}</dd>
                    @endif
                @endforeach
            </dl>
            @if ($changes)
                <h3 id="audit-changes">Changes</h3>
                <table aria-labelledby="audit-changes">
                    <thead><tr><th scope="col">Field</th><th scope="col">Before</th><th scope="col">After</th></tr></thead>
                    <tbody>
                        @foreach ($changes as $field)
                            <tr><th scope="row">{{ \Illuminate\Support\Str::headline($field) }}</th>
                                <td>{{ $display($before[$field] ?? null) }}</td><td>{{ $display($after[$field] ?? null) }}</td></tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
            <details>
                <summary>Technical details</summary>
                <dl>
                    <dt>Request ID</dt><dd>{{ $entry->request_id ?: 'Not recorded' }}</dd>
                    <dt>IP address</dt><dd>{{ $entry->ip_address ?: 'Not recorded' }}</dd>
                </dl>
            </details>
        </article>
    </section>
@endsection
