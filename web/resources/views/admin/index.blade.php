@extends('layouts.admin')

@use('App\Models\AccountRole')
@use('App\Models\AccountStatus')
@use('App\Models\Municipality')

@section('title', 'Admin overview')
@section('main-class', 'admin-dashboard-main')

@section('content')
    <div class="dashboard-page-title">
        <p>Administration / Admin overview</p>
        <h1>Admin overview</h1>
    </div>
    <x-admin.feedback :validation="false" />

    <div class="admin-record-sections dashboard-overview">
        <section aria-labelledby="dashboard-metrics-heading">
            <div class="dashboard-section-heading dashboard-metrics-heading">
                <h2 id="dashboard-metrics-heading">Admin Dashboard</h2>
            </div>
            <div class="dashboard-metrics" aria-label="System overview">
                @foreach ([
                    ['Registered associations', 'Associations', 'associations', 'association', route('admin.associations.index')],
                    ['Total System Users', 'Total System Users', 'users', 'members', route('admin.workspace.users')],
                    ['Active Field Officers', 'Field Officers', 'field_officers', 'officer', route('admin.workspace.users', [
                        'role' => AccountRole::FieldOfficer->value, 'status' => AccountStatus::Active->value,
                    ])],
                    ['Number of Projects', 'Number of Projects', 'projects', 'project', route('admin.projects.index')],
                ] as [$label, $shortLabel, $metric, $icon, $url])
                    @php
                        $value = number_format($counts[$metric] ?? 0);
                    @endphp
                    <a class="workspace-card dashboard-metric dashboard-metric-link" href="{{ $url }}" aria-label="{{ $label }}: {{ $value }}">
                        <p class="dashboard-metric-value">{{ $value }}</p>
                        <h3 class="dashboard-metric-label"><span>{{ $label }}</span><span>{{ $shortLabel }}</span></h3>
                        <span class="workspace-icon-tile"><x-workspace-icon :name="$icon" /></span>
                    </a>
                @endforeach
            </div>
        </section>

        <div class="dashboard-overview-grid">
            @php
                $otherAttentionCount = ($attention['issues'] ?? 0) + ($attention['invitations'] ?? 0);
                $reviewNeeded = ($attention['claims'] ?? 0) + $otherAttentionCount > 0;
            @endphp
            <section class="workspace-card admin-record-panel dashboard-attention" aria-labelledby="attention-heading"
                data-other-attention-count="{{ $otherAttentionCount }}" data-initial-claims="{{ $attention['claims'] ?? 0 }}">
                <div class="admin-record-panel-heading">
                    <h2 id="attention-heading">Needs attention</h2>
                    <span class="{{ $reviewNeeded ? 'dashboard-review-state' : 'dashboard-clear-state' }}" data-attention-status>{{ $reviewNeeded ? 'Review needed' : 'All clear' }}</span>
                </div>
                <div class="dashboard-attention-labels" aria-hidden="true"><span>Queue item</span><span>Scope</span><span>Count</span><span>Action</span></div>
                <ul class="admin-dashboard-links" role="list">
                    @foreach ([
                        ['claims', 'Association Account Requests', 'Claim reviews and account approvals', 'Open requests', route('admin.claims.index', ['state' => 'needs-review'])],
                        ['issues', 'Projects with open issues', 'Site monitoring', 'Review projects', route('admin.projects.index', ['attention' => 'open-issues'])],
                        ['invitations', 'Expired staff invitations', 'System users', 'Manage users', route('admin.invitations.index', ['state' => 'expired'])],
                        ['municipalities', 'Municipalities without association', 'Cebu coverage', 'Area management', route('admin.areas.index', ['municipalities' => 'all', 'coverage' => 'no-association'])],
                    ] as [$key, $label, $scope, $action, $url])
                        <li><a href="{{ $url }}"><span>{{ $label }}</span><small>{{ $scope }}</small><strong @if ($key === 'claims') data-account-request-count @endif>{{ number_format($attention[$key] ?? 0) }}</strong><small>{{ $action }}</small></a></li>
                    @endforeach
                </ul>
            </section>

            <section class="workspace-card admin-record-panel dashboard-coverage" aria-labelledby="coverage-heading">
                <div class="admin-record-panel-heading">
                    <h2 id="coverage-heading">Cebu Coverage</h2>
                    <span class="dashboard-coverage-total">{{ number_format($coverage->sum()) }} total</span>
                    <a class="dashboard-coverage-view" href="{{ route('admin.areas.index', ['municipalities' => 'all']) }}">View all<span class="workspace-sr-only"> Cebu municipalities</span></a>
                </div>
                @php($coverageTotal = max(1, (int) $coverage->sum()))
                <div class="dashboard-coverage-chart" role="img" aria-label="Municipality activity: {{ number_format($coverage->get('active', 0)) }} active, {{ number_format($coverage->get('inactive', 0)) }} inactive, and {{ number_format($coverage->get('no-association', 0)) }} with no association.">
                    @foreach (Municipality::ACTIVITY_STATUSES as $value => $label)
                        @php($barHeight = (int) round(($coverage->get($value, 0) / $coverageTotal) * 100))
                        <div class="dashboard-chart-column">
                            <span class="dashboard-chart-value">{{ number_format($coverage->get($value, 0)) }}</span>
                            <div class="dashboard-chart-track" aria-hidden="true"><span class="dashboard-chart-bar dashboard-chart-bar-{{ str_replace('-', '', $value) }}" style="--bar-height: {{ $barHeight }}%"></span></div>
                            <span class="dashboard-chart-label">{{ $value === 'no-association' ? 'Unassigned' : $label }} ({{ number_format($coverage->get($value, 0)) }})</span>
                        </div>
                    @endforeach
                </div>
                <ul class="admin-dashboard-links dashboard-coverage-links" role="list">
                    @foreach (Municipality::ACTIVITY_STATUSES as $value => $label)
                        <li><a href="{{ route('admin.areas.index', ['municipalities' => 'all', 'coverage' => $value]) }}"><span>{{ $label }}</span><strong>{{ number_format($coverage->get($value, 0)) }}</strong></a></li>
                    @endforeach
                </ul>
                <a class="dashboard-coverage-all" href="{{ route('admin.areas.index', ['municipalities' => 'all']) }}">View all Cebu municipalities <x-workspace-icon name="arrow" /></a>
            </section>
        </div>

        <section class="workspace-card admin-record-panel dashboard-quick-access" aria-labelledby="quick-access-heading">
            <div class="admin-record-panel-heading">
                <h2 id="quick-access-heading">Quick access</h2>
                <span class="dashboard-section-note">Common workflows</span>
            </div>
            <nav class="dashboard-shortcuts" aria-label="Common Admin workflows">
                <a href="{{ route('admin.associations.create') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="plus" /></span>
                    <span><strong>Establish association</strong><small>Start a new registration</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
                <a href="{{ route('admin.areas.index') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="area" /></span>
                    <span><strong>Area management</strong><small>Municipalities &amp; barangays</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
                <a href="{{ route('admin.associations.index') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="members" /></span>
                    <span><strong>Member roster</strong><small>View association rosters</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
                <a href="{{ route('admin.invitations.index') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="officer" /></span>
                    <span><strong>Invite field officer</strong><small>Assign &amp; send an invite</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
                <a href="{{ route('admin.workspace.schedules') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="project" /></span>
                    <span><strong>Schedules</strong><small>Deliveries &amp; milestones</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
                <a href="{{ route('admin.workspace.timeline') }}">
                    <span class="workspace-icon-tile"><x-workspace-icon name="overview" /></span>
                    <span><strong>Timeline</strong><small>Confirmed activity log</small></span>
                    <x-workspace-icon name="arrow" />
                </a>
            </nav>
        </section>

        @if (isset($associations) && ($associations->isNotEmpty() || $associations->hasPages()))
            <section class="workspace-card admin-record-panel dashboard-recent-associations" aria-labelledby="recent-associations-heading">
                <div class="admin-record-panel-heading">
                    <h2 id="recent-associations-heading">Recent associations</h2>
                    <a href="{{ route('admin.associations.index') }}">View all associations</a>
                </div>
                @if ($associations->isNotEmpty())
                    <x-admin.record-table label="Recent association records" class="admin-compact-table dashboard-association-table">
                        <thead>
                            <tr>
                                <th scope="col">Association</th>
                                <th scope="col">Area</th>
                                <th scope="col">Field Officer</th>
                                <th scope="col">Members</th>
                                <th scope="col">President</th>
                                <th scope="col">Activity</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($associations as $association)
                                @php($activityStatus = $association->barangay->municipality->activityStatus())
                                <tr>
                                    <th scope="row"><a href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a></th>
                                    <td data-label="Area">{{ $association->barangay->municipality->name }} · {{ $association->barangay->name }}</td>
                                    <td data-label="Field Officer">
                                        @if ($officer = $association->currentFieldAssignment?->officer)
                                            {{ trim($officer->first_name.' '.$officer->last_name) }}
                                        @else
                                            No current Field Officer
                                        @endif
                                    </td>
                                    <td data-label="Members"><a href="{{ route('admin.associations.members.index', $association) }}">{{ number_format($association->member_count) }}<span class="workspace-sr-only"> members in {{ $association->name }}</span></a></td>
                                    <td data-label="President">
                                        @if ($president = $association->currentPresidentTerm?->membership)
                                            {{ trim($president->first_name.' '.$president->last_name) }}
                                        @else
                                            <span><span class="admin-record-note">No President recorded</span><br>
                                                <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint President</a></span>
                                        @endif
                                    </td>
                                    <td data-label="Municipality activity"><span class="dashboard-activity-badge dashboard-activity-{{ str_replace('-', '', $activityStatus) }}">{{ Municipality::ACTIVITY_STATUSES[$activityStatus] }}</span></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </x-admin.record-table>
                @else
                    <p class="admin-record-empty">No association records yet.</p>
                @endif
                <x-admin.record-pagination :records="$associations" label="Recent association pages" />
            </section>
        @endif
    </div>
@endsection
