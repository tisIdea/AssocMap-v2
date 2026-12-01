@extends('layouts.admin')

@section('title', 'Admin overview')

@section('content')
    <header class="dashboard-heading">
        <div>
            <p class="workspace-eyebrow">System Administrator</p>
            <h1>Admin overview</h1>
            <p>Welcome, {{ auth('web')->user()->first_name }}. Here’s your association workspace at a glance.</p>
        </div>
        <a class="workspace-button" href="{{ route('admin.associations.create') }}"><x-workspace-icon name="plus" /> Establish association</a>
    </header>

    @if (session('status'))
        <p class="workspace-notice" role="status">{{ session('status') }}</p>
    @endif

    <section class="dashboard-metrics" aria-label="Registration overview">
        <article class="workspace-card dashboard-metric">
            <div class="dashboard-metric-label"><h2>Registered associations</h2><span class="workspace-icon-tile"><x-workspace-icon name="association" /></span></div>
            <p class="dashboard-metric-value">{{ number_format($counts['associations']) }}</p>
            <p>Unarchived associations in the register.</p>
        </article>
        <article class="workspace-card dashboard-metric">
            <div class="dashboard-metric-label"><h2>Roster memberships</h2><span class="workspace-icon-tile"><x-workspace-icon name="members" /></span></div>
            <p class="dashboard-metric-value">{{ number_format($counts['memberships']) }}</p>
            <p>Current memberships in unarchived associations.</p>
        </article>
        <article class="workspace-card dashboard-metric">
            <div class="dashboard-metric-label"><h2>Active Field Officers</h2><span class="workspace-icon-tile"><x-workspace-icon name="officer" /></span></div>
            <p class="dashboard-metric-value">{{ number_format($counts['field_officers']) }}</p>
            <p>Active accounts with the Field Officer role.</p>
        </article>
    </section>

    <section class="workspace-card dashboard-quick-access" aria-labelledby="quick-access-heading">
        <div class="dashboard-section-heading">
            <div><p class="workspace-eyebrow">Get started</p><h2 id="quick-access-heading">Association registration</h2></div>
            <span class="dashboard-section-note">One association. One approved roster.</span>
        </div>
        <div class="dashboard-shortcuts">
            <a href="{{ route('admin.associations.create') }}">
                <span class="workspace-icon-tile"><x-workspace-icon name="plus" /></span>
                <span><strong>Establish an association</strong><small>Record details, assign a Field Officer, and review members.</small></span>
                <x-workspace-icon name="arrow" />
            </a>
            <a href="{{ route('admin.associations.template') }}">
                <span class="workspace-icon-tile"><x-workspace-icon name="download" /></span>
                <span><strong>Download the roster template</strong><small>Prepare at least 15 distinct members for review.</small></span>
                <x-workspace-icon name="arrow" />
            </a>
        </div>
    </section>

    <section class="workspace-card dashboard-register" aria-labelledby="recent-associations-heading">
        <div class="dashboard-section-heading">
            <div><p class="workspace-eyebrow">Association register</p><h2 id="recent-associations-heading">Recent associations</h2></div>
            <p class="dashboard-section-note">Updated <time datetime="{{ $updatedAt->toIso8601String() }}">{{ $updatedAt->format('M j, Y · g:i a') }}</time><br>Asia/Manila</p>
        </div>
        @if ($associations->isEmpty())
            <div class="dashboard-empty">
                <span class="workspace-icon-tile"><x-workspace-icon name="association" /></span>
                <h3>No associations recorded.</h3>
                <p>Start with the association details, an eligible Field Officer, and a CSV of at least 15 distinct members. You’ll review the roster before anything is saved.</p>
                <a class="workspace-button" href="{{ route('admin.associations.create') }}">Establish your first association <x-workspace-icon name="arrow" /></a>
            </div>
        @else
            <p class="dashboard-register-help" id="register-help">Newest registrations first. Member counts use current roster memberships; a person belonging to two associations counts once in each. Scroll within the table to see every column on a small screen.</p>
            <div class="association-table-wrapper" role="region" aria-label="Recent association records" aria-describedby="register-help" tabindex="0">
                <table class="association-table dashboard-association-table">
                    <caption class="workspace-sr-only">Recent unarchived associations and their current officers and members</caption>
                    <thead>
                        <tr>
                            <th scope="col">Association</th>
                            <th scope="col">Municipality / barangay</th>
                            <th scope="col">Field Officer</th>
                            <th scope="col">Members</th>
                            <th scope="col">President</th>
                            <th scope="col">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($associations as $association)
                            <tr>
                                <th scope="row"><a href="{{ route('admin.associations.show', $association) }}">{{ $association->name }}</a></th>
                                <td>{{ $association->barangay->municipality->name }}<small>{{ $association->barangay->name }}</small></td>
                                <td>
                                    @if ($officer = $association->currentFieldAssignment?->officer)
                                        {{ trim($officer->first_name.' '.$officer->last_name) }}
                                    @else
                                        <span class="dashboard-muted">No current Field Officer recorded</span>
                                    @endif
                                </td>
                                <td class="dashboard-member-count">{{ number_format($association->member_count) }}</td>
                                <td>
                                    @if ($president = $association->currentPresidentTerm?->membership)
                                        {{ trim($president->first_name.' '.$president->last_name) }}
                                    @else
                                        <span class="dashboard-muted">No President recorded</span>
                                    @endif
                                </td>
                                <td>
                                    <a class="dashboard-table-link" href="{{ route('admin.associations.members.index', $association) }}">View roster</a><br>
                                    <a class="dashboard-table-link" href="{{ route('admin.associations.president.edit', $association) }}">Appoint President <x-workspace-icon name="arrow" /></a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <div class="dashboard-register-footer">
                <a href="{{ route('admin.associations.index') }}">View all associations</a>
                @if ($associations->hasPages())
                    <nav class="association-pagination" aria-label="Association pages">
                        @if ($associations->onFirstPage())
                            <span aria-disabled="true">Previous</span>
                        @else
                            <a href="{{ $associations->previousPageUrl() }}" rel="prev">Previous</a>
                        @endif
                        <span>Page {{ $associations->currentPage() }} of {{ $associations->lastPage() }}</span>
                        @if ($associations->hasMorePages())
                            <a href="{{ $associations->nextPageUrl() }}" rel="next">Next</a>
                        @else
                            <span aria-disabled="true">Next</span>
                        @endif
                    </nav>
                @endif
            </div>
        @endif
    </section>
@endsection
