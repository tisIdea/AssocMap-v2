@extends('layouts.admin')

@use('App\Models\Municipality')

@section('title', 'Admin overview')

@section('content')
    <x-admin.page-header title="Admin overview">
        <a class="workspace-button" href="{{ route('admin.associations.create') }}"><x-workspace-icon name="plus" /> Establish association</a>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

    @if (array_sum($counts) || array_sum($attention) || $coverage->isNotEmpty())
    <div class="admin-record-sections">
        <section class="dashboard-metrics" aria-label="Registration overview">
            @foreach ([
                ['Registered associations', 'associations', 'association', route('admin.associations.index')],
                ['Roster memberships', 'memberships', 'members', route('admin.workspace.members')],
                ['Active Field Officers', 'field_officers', 'officer', route('admin.workspace.users')],
            ] as [$label, $metric, $icon, $url])
                <article class="workspace-card dashboard-metric">
                    <div class="dashboard-metric-label">
                        <h2>@if ($url)<a href="{{ $url }}">{{ $label }}</a>@else{{ $label }}@endif</h2>
                        <span class="workspace-icon-tile"><x-workspace-icon :name="$icon" /></span>
                    </div>
                    <p class="dashboard-metric-value">{{ number_format($counts[$metric]) }}</p>
                </article>
            @endforeach
        </section>

        <div class="admin-overview-grid">
            <section class="workspace-card admin-record-panel" aria-labelledby="attention-heading">
                <div class="admin-record-panel-heading"><h2 id="attention-heading">Needs attention</h2></div>
                <ul class="admin-dashboard-links" role="list">
                    <li><a href="{{ route('admin.claims.index', ['state' => 'needs-review']) }}">Membership claims awaiting review <strong>{{ $attention['claims'] }}</strong></a></li>
                    <li><a href="{{ route('admin.projects.index', ['attention' => 'open-issues']) }}">Projects with open issues <strong>{{ $attention['issues'] }}</strong></a></li>
                    <li><a href="{{ route('admin.invitations.index', ['state' => 'expired']) }}">Expired Field Officer invitations <strong>{{ $attention['invitations'] }}</strong></a></li>
                </ul>
            </section>
            <section class="workspace-card admin-record-panel" aria-labelledby="coverage-heading">
                <div class="admin-record-panel-heading"><h2 id="coverage-heading">Cebu project activity</h2></div>
                <ul class="admin-dashboard-links" role="list">
                    @foreach (Municipality::ACTIVITY_STATUSES as $value => $label)
                        <li><a href="{{ route('admin.areas.index', ['municipalities' => 'all', 'coverage' => $value]) }}">{{ $label }} <strong>{{ $coverage->get($value, 0) }}</strong></a></li>
                    @endforeach
                    <li><a href="{{ route('admin.areas.index', ['municipalities' => 'all']) }}">View all Cebu municipalities <x-workspace-icon name="arrow" /></a></li>
                </ul>
            </section>
        </div>

        @if ($associations->isNotEmpty() || $associations->hasPages())
        <section class="workspace-card admin-record-panel" aria-labelledby="recent-associations-heading">
            <div class="admin-record-panel-heading">
                <h2 id="recent-associations-heading">Recent associations</h2>
                <a href="{{ route('admin.associations.index') }}">View all associations</a>
            </div>
            @if ($associations->isNotEmpty())
                <x-admin.record-table label="Recent association records" class="admin-compact-table">
                    <thead>
                        <tr>
                            <th scope="col">Association</th>
                            <th scope="col">Area</th>
                            <th scope="col">Field Officer</th>
                            <th scope="col">Members</th>
                            <th scope="col">President</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($associations as $association)
                            <tr>
                                <th scope="row"><a href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a></th>
                                <td data-label="Area"><span>{{ $association->barangay->municipality->name }}<br>{{ $association->barangay->name }}</span></td>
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
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.record-table>
            @endif
            <x-admin.record-pagination :records="$associations" label="Recent association pages" />
        </section>
        @endif
    </div>
    @endif
@endsection
