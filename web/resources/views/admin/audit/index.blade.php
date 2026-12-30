@extends('layouts.admin')

@section('title', 'Audit Log')

@push('styles')
    @vite('resources/css/admin/audit.css')
@endpush
@push('scripts')
    @vite('resources/js/audit-panel.js')
@endpush

@section('content')
    @php
        $categories = ['' => 'All activity', 'accounts_access' => 'Accounts and access', 'associations' => 'Associations', 'projects' => 'Projects', 'operations' => 'Operations'];
        $snapshot = ['anchor_at' => $filters['anchor_at']];
        $active = array_filter(Arr::except($filters, ['anchor_at', 'cursor']), fn ($value) => filled($value));
        $pageFilters = $active + $snapshot;
        $tabFilters = Arr::except($pageFilters, 'category');
        $filterCount = count(Arr::except($active, ['category', 'actor_id']));
        $captured = \Illuminate\Support\Carbon::parse($filters['anchor_at'], 'UTC')->timezone('Asia/Manila');
    @endphp

    <x-admin.page-header title="Audit Log" class="audit-heading"
        :description="'Activity through '.$captured->format('M j, Y, g:i:s A').' (Manila time)'">
        <a class="workspace-button workspace-button-secondary" href="{{ route('admin.workspace.audit-log', $active) }}">
            <x-icon name="refresh-cw" width="17" height="17" /> Refresh
        </a>
        @if ($entries->isNotEmpty())
            <a class="workspace-button workspace-button-secondary" href="{{ route('admin.audit-logs.export', $pageFilters) }}">
                <x-icon name="download" width="17" height="17" /> Export CSV
            </a>
        @endif
    </x-admin.page-header>
    <x-admin.feedback heading="Could not complete the request." />

    <div class="audit-log">
        <div class="workspace-card">
            <nav aria-label="Audit categories" class="workspace-tabs">
                @foreach ($categories as $value => $label)
                    <a href="{{ route('admin.workspace.audit-log', $value === '' ? $tabFilters : ['category' => $value] + $tabFilters) }}"
                        @if (($filters['category'] ?? '') === $value) aria-current="page" @endif>{{ $label }}</a>
                @endforeach
            </nav>
            <button type="button" class="audit-toggle" hidden aria-controls="audit-filters" aria-expanded="{{ $errors->any() ? 'true' : 'false' }}">
                <x-icon name="filter" width="18" height="18" />
                Search and filters @if ($filterCount) ({{ $filterCount }} active) @endif
                <x-icon name="chevron-right" width="16" height="16" />
            </button>
            <form id="audit-filters" method="GET" action="{{ route('admin.workspace.audit-log') }}" class="audit-filters" role="search" aria-label="Filter audit activity">
                @foreach (Arr::only($pageFilters, ['anchor_at', 'category', 'actor_id']) as $key => $value)
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endforeach
                <label class="audit-search">Search
                    <input type="search" name="q" value="{{ $filters['q'] ?? '' }}" placeholder="Actor or action" maxlength="100">
                </label>
                <label>Event
                    <select name="event">
                        <option value="">All events</option>
                        @foreach ($events as $event)
                            <option value="{{ $event->event }}" @selected(($filters['event'] ?? '') === $event->event)>{{ $event->action }}</option>
                        @endforeach
                    </select>
                </label>
                <label>Outcome
                    <select name="outcome">
                        <option value="">All outcomes</option>
                        @foreach (['success' => 'Success', 'failed' => 'Failed', 'denied' => 'Denied'] as $key => $label)
                            <option value="{{ $key }}" @selected(($filters['outcome'] ?? '') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label>From
                    <input type="date" name="from" value="{{ $filters['from'] ?? '' }}">
                </label>
                <label>To
                    <input type="date" name="to" value="{{ $filters['to'] ?? '' }}">
                </label>
                <div class="audit-actions">
                    <button class="workspace-button" type="submit">Apply filters</button>
                    @if ($active)
                        <a href="{{ route('admin.workspace.audit-log', $snapshot) }}">Clear filters</a>
                    @endif
                </div>
            </form>
            @isset($active['actor_id'])
                <div class="audit-actor">
                    <span>Actor <strong>{{ $entries->first()?->actor_name ?: $active['actor_id'] }}</strong></span>
                    <a href="{{ route('admin.workspace.audit-log', Arr::except($pageFilters, 'actor_id')) }}">Remove actor filter</a>
                </div>
            @endisset
        </div>

        @if ($entries->isEmpty())
            <section class="workspace-card dashboard-empty audit-empty">
                <x-icon name="receipt" width="32" height="32" />
                @if ($active)
                    <h2>No activity matches these filters.</h2>
                    <p>Try a wider date range or <a href="{{ route('admin.workspace.audit-log', $snapshot) }}">clear the filters</a> to see all activity.</p>
                @else
                    <h2>No audit activity has been recorded yet.</h2>
                    <p>Refresh to check for new activity.</p>
                @endif
            </section>
        @else
            <x-admin.record-table label="Audit activity, newest first" class="audit-table">
                <thead>
                    <tr>
                        <th scope="col" aria-sort="descending">Date and time</th>
                        <th scope="col">Actor</th>
                        <th scope="col">Action</th>
                        <th scope="col">Record</th>
                        <th scope="col">Outcome</th>
                        <th scope="col"><span class="workspace-sr-only">Details</span></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($entries as $entry)
                        @php
                            $when = \Illuminate\Support\Carbon::parse($entry->occurred_at, 'UTC')->timezone('Asia/Manila');
                            $actor = $entry->actor_name ?: 'Unnamed account';
                        @endphp
                        <tr>
                            <td class="audit-time">
                                <time datetime="{{ $when->toIso8601String() }}">{{ $when->format('M j, Y') }} <small>{{ $when->format('g:i:s A') }}</small></time>
                            </td>
                            <td class="audit-user">
                                @if ($entry->actor_id)
                                    <a href="{{ route('admin.workspace.audit-log', ['actor_id' => $entry->actor_id] + $pageFilters) }}"
                                        aria-label="Filter by actor {{ $actor }}">{{ $actor }}</a>
                                @else
                                    System or unknown
                                @endif
                                @if ($entry->actor_role)<small>{{ Str::headline($entry->actor_role) }}</small>@endif
                            </td>
                            <th scope="row" class="audit-action">{{ $entry->action }}<small>{{ $categories[$entry->category] }}</small></th>
                            <td class="audit-record">
                                {{ $entry->subject_type ? Str::headline($entry->subject_type) : 'Not recorded' }}
                                @if ($entry->subject_id)<small title="{{ $entry->subject_id }}">{{ $entry->subject_id }}</small>@endif
                            </td>
                            <td class="audit-result"><span class="audit-outcome" data-outcome="{{ $entry->outcome }}">{{ ucfirst($entry->outcome) }}</span></td>
                            <td class="audit-open">
                                <a data-audit-detail href="{{ route('admin.audit-logs.show', ['id' => $entry->id] + $filters) }}">
                                    View details<span class="workspace-sr-only"> for {{ $entry->action }} at {{ $when->format('M j, Y, g:i:s A') }}</span>
                                    <x-icon name="chevron-right" width="16" height="16" />
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </x-admin.record-table>
        @endif

        @if ($entries->hasPages())
            <nav aria-label="Audit log pages" class="audit-pages">
                @if ($entries->previousPageUrl())
                    <a class="workspace-button workspace-button-secondary" href="{{ $entries->previousPageUrl() }}" rel="prev">Newer activity</a>
                @endif
                @if ($entries->nextPageUrl())
                    <a class="workspace-button workspace-button-secondary" href="{{ $entries->nextPageUrl() }}" rel="next">Older activity</a>
                @endif
            </nav>
        @endif
    </div>

    <dialog class="audit-dialog" aria-labelledby="audit-detail-title">
        <header>
            <h2 id="audit-detail-title">Audit details</h2>
            <button type="button" data-audit-close aria-label="Close audit details" autofocus><x-icon name="close" width="20" height="20" /></button>
        </header>
        <div data-audit-content aria-live="polite"></div>
    </dialog>
@endsection
