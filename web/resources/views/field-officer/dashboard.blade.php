@extends('layouts.field-officer')

@section('title', 'Dashboard')
@section('workspace-current-route', 'field-officer.index')
@section('main-class', 'field-dashboard')

@section('content')
    <div class="field-dashboard-mobile-heading">
        <p>Field Officer workspace / Dashboard</p>
        <h1>Dashboard</h1>
    </div>
    @if ($dashboardUnavailable ?? false)
        <p role="alert" class="workspace-card admin-record-panel">The dashboard could not load. <a href="{{ route('field-officer.index') }}">Try again</a>.</p>
    @else
        <section aria-labelledby="field-metrics">
            <div class="field-dashboard-metrics-heading">
                <h2 id="field-metrics">Key Metrics</h2>
                <p>Assigned associations, pending field reviews, and upcoming activities</p>
            </div>
            <div class="field-dashboard-metrics">
                @foreach ([
                    [$assignedCount, 'Assigned associations', 'Associations', 'building', route('field-officer.associations.index')],
                    [$activeCount, 'Active projects', 'Active projects', 'folder-kanban', route('field-officer.workspace.projects', ['attention' => 'active'])],
                    [$rosterCount, 'Roster memberships', 'Memberships', 'users', route('field-officer.workspace.members')],
                    [$pendingCount, 'Pending field reviews', 'Reviews', 'clipboard-check', route('field-officer.index', ['attention' => 'all']).'#needs-attention'],
                ] as [$value, $label, $shortLabel, $icon, $url])
                    <a class="workspace-card field-dashboard-metric dashboard-metric-link" href="{{ $url }}" aria-label="{{ $label }}: {{ number_format($value) }}">
                        <div>
                            <strong>{{ number_format($value) }}</strong>
                            <span class="field-dashboard-metric-label">{{ $label }}</span>
                            <span class="field-dashboard-metric-short">{{ $shortLabel }}</span>
                        </div>
                        <span class="workspace-icon-tile"><x-icon :name="$icon" width="21" height="21" /></span>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="field-dashboard-priority">
            <section class="workspace-card" aria-labelledby="field-attention" id="needs-attention" tabindex="-1">
                <header class="field-dashboard-panel-heading">
                    <h2 id="field-attention">Needs Attention</h2>
                    <x-admin.status class="field-dashboard-amber">{{ $pendingCount }} {{ Str::plural('item', $pendingCount) }}</x-admin.status>
                    @if ($attentionPages)
                        <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ route('field-officer.index') }}#needs-attention">Show top three</a>
                    @elseif ($pendingCount > 3)
                        <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ route('field-officer.index', ['attention' => 'all']) }}#needs-attention">View All</a>
                    @endif
                </header>
                @if ($attention->isNotEmpty())
                    <x-admin.record-table label="Needs attention" class="field-dashboard-table field-dashboard-attention">
                        <thead role="rowgroup">
                            <tr role="row"><th scope="col" role="columnheader">Task</th><th scope="col" role="columnheader">Details</th><th scope="col" role="columnheader">Status</th><th scope="col" role="columnheader">Action</th></tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach ($attention as $item)
                                <tr role="row">
                                    <th scope="row" role="rowheader">{{ $item['task'] }}</th>
                                    <td role="cell" class="field-dashboard-detail">{{ $item['detail'] }}</td>
                                    <td role="cell" class="field-dashboard-attention-status">
                                        <x-admin.status :class="$item['status'] === 'For Review' ? 'field-dashboard-blue' : 'field-dashboard-amber'">{{ $item['status'] }}</x-admin.status>
                                    </td>
                                    <td role="cell" class="field-dashboard-row-action">
                                        <a class="workspace-button {{ $loop->first ? '' : 'workspace-button-secondary' }}" href="{{ $item['url'] }}"
                                            aria-label="{{ $item['action'] }} {{ $item['detail'] }}">{{ $item['action'] }}</a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-admin.record-table>
                    @if ($attentionPages)
                        <x-admin.record-pagination :records="$attentionPages->fragment('needs-attention')" label="Field review pages" />
                    @endif
                @else
                    <p class="admin-record-empty">Nothing needs attention.</p>
                @endif
            </section>

            <section class="workspace-card field-dashboard-progress" aria-labelledby="field-progress">
                <header class="field-dashboard-panel-heading">
                    <h2 id="field-progress">Delivery Progress</h2>
                    @if ($progress)
                        <a class="workspace-button workspace-button-secondary field-dashboard-panel-link field-dashboard-progress-link" href="{{ $progress['url'] }}">View All</a>
                        <span class="field-dashboard-mobile-percent">{{ $progress['percent'] }}%</span>
                    @endif
                </header>
                @if ($progress)
                    @php
                        $maximum = max(100, (int) ceil($progress['percent'] / 50) * 50);
                        $coordinates = collect($progress['weeks'])->map(fn ($week, $index) => [
                            'x' => 40 + $index * 118,
                            'y' => 99 - (80 * $week['percent'] / $maximum),
                        ]);
                        $points = $coordinates->map(fn ($point) => $point['x'].','.number_format($point['y'], 2, '.', ''))->implode(' ');
                    @endphp
                    <figure class="field-dashboard-chart">
                        <svg viewBox="0 0 300 125" role="img" aria-labelledby="field-chart-title field-chart-description">
                            <title id="field-chart-title">Cumulative delivered percentage</title>
                            <desc id="field-chart-description">
                                @foreach ($progress['weeks'] as $week)
                                    Week of {{ $week['week'] }}: {{ $week['percent'] }}%.
                                @endforeach
                            </desc>
                            <defs>
                                <linearGradient id="field-progress-fill" x2="0%" y2="100%">
                                    <stop stop-color="currentColor" stop-opacity=".22" />
                                    <stop offset="1" stop-color="currentColor" stop-opacity=".025" />
                                </linearGradient>
                            </defs>
                            <path d="M32 19H286 M32 59H286 M32 99H286" class="field-dashboard-chart-grid" />
                            <g class="field-dashboard-chart-axis" text-anchor="end">
                                <text x="29" y="23">{{ $maximum }}%</text>
                                <text x="29" y="63">{{ $maximum / 2 }}%</text>
                                <text x="29" y="103">0%</text>
                            </g>
                            <polygon points="40,99 {{ $points }} 276,99" fill="url(#field-progress-fill)" />
                            <polyline points="{{ $points }}" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linejoin="round" />
                            @foreach ($coordinates as $index => $point)
                                <circle cx="{{ $point['x'] }}" cy="{{ $point['y'] }}" r="3.8" fill="currentColor" stroke="white" stroke-width="1.4">
                                    <title>{{ $progress['weeks'][$index]['week'] }} · {{ $progress['weeks'][$index]['percent'] }}%</title>
                                </circle>
                                <text class="field-dashboard-chart-axis" x="{{ $point['x'] }}" y="120" text-anchor="middle">{{ $progress['weeks'][$index]['week'] }}</text>
                            @endforeach
                        </svg>
                        <figcaption><span>{{ $progress['item'] }} delivered</span><strong>{{ $progress['received'] }} / {{ $progress['planned'] }} {{ $progress['unit'] }} ({{ $progress['percent'] }}%)</strong></figcaption>
                    </figure>
                @else
                    <p class="admin-record-empty">No planned deliveries for active projects.</p>
                @endif
            </section>
        </div>

        <div class="field-dashboard-details">
            <section class="workspace-card" aria-labelledby="field-associations">
                <header class="field-dashboard-panel-heading">
                    <h2 id="field-associations">Assigned Associations</h2>
                    <span>{{ $assignedCount }} assigned</span>
                    @if ($assignedCount)
                        <a class="field-dashboard-panel-link" href="{{ route('field-officer.workspace.projects') }}">View all projects</a>
                    @endif
                </header>
                @if ($associations->isNotEmpty())
                    <x-admin.record-table label="Assigned associations" class="field-dashboard-table field-dashboard-associations">
                        <thead role="rowgroup">
                            <tr role="row"><th scope="col" role="columnheader">Association</th><th scope="col" role="columnheader">Area</th><th scope="col" role="columnheader">Roster status</th><th scope="col" role="columnheader">Action</th></tr>
                        </thead>
                        <tbody role="rowgroup">
                            @foreach ($associations as $association)
                                <tr role="row">
                                    <th scope="row" role="rowheader">{{ $association->name }}</th>
                                    <td role="cell" class="field-dashboard-detail">{{ $association->barangay->municipality->name }} · {{ $association->barangay->name }}</td>
                                    <td role="cell">
                                        <x-admin.status :active="! $association->initial_roster_pending" :class="$association->initial_roster_pending ? 'field-dashboard-amber' : ''">
                                            {{ $association->initial_roster_pending ? 'Pending' : 'Active · '.number_format($association->roster_count ?? 0) }}
                                        </x-admin.status>
                                    </td>
                                    <td role="cell" class="field-dashboard-row-action"><a href="{{ route('field-officer.associations.show', $association) }}">View Association</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-admin.record-table>
                @else
                    <p class="admin-record-empty">You have no current association assignments.</p>
                @endif
            </section>

            <section class="workspace-card" aria-labelledby="field-upcoming">
                <header class="field-dashboard-panel-heading">
                    <h2 id="field-upcoming">Upcoming Activities</h2>
                    <span>Next 7 days</span>
                </header>
                <ul class="field-dashboard-activities">
                    @forelse ($upcoming as $activity)
                        @php
                            [$title, $status, $tone] = match ($activity->kind) {
                                'training' => [$activity->title, \App\Services\ProjectTrainingRecords::label('scheduled', $activity->activity_date), ''],
                                'readiness' => [$activity->title.' readiness check', 'Pending Ready', 'field-dashboard-amber'],
                                'batch' => [$activity->title.' delivery batch', 'Scheduled', 'field-dashboard-blue'],
                                'delivery' => [\App\Services\StockingMaterial::deliveryLabel($activity->title).' delivery', 'Scheduled', 'field-dashboard-blue'],
                            };
                        @endphp
                        <li>
                            <div>
                                <strong>{{ $title }}</strong>
                                <span class="field-dashboard-detail">
                                    @if ($activity->kind === 'readiness') Before delivery on @endif
                                    <time datetime="{{ $activity->activity_date }}">{{ \Carbon\CarbonImmutable::parse($activity->activity_date)->format('M j, Y') }}</time>
                                </span>
                            </div>
                            <x-admin.status :active="$activity->kind === 'training'" :class="$tone">{{ $status }}</x-admin.status>
                        </li>
                    @empty
                        <li class="admin-record-empty">No activities scheduled in the next 7 days.</li>
                    @endforelse
                </ul>
            </section>
        </div>
    @endif
@endsection
