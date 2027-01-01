@extends('layouts.member')
@use('App\Models\AssociationPosition')
@use('App\Models\ProjectStatus')
@section('title', 'My Association')
@section('main-class', 'field-dashboard member-dashboard')
@push('styles')
    @vite('resources/css/admin/dashboard.css')
@endpush

@section('content')
    @php
        $location = collect([$association->barangay?->name, $association->barangay?->municipality?->name])->filter()->join(', ') ?: 'Location unavailable';
        $role = collect($positions)->map(fn ($position) => AssociationPosition::from($position)->label())->join(', ') ?: 'Member';
        $roster = route('member.associations.roster', $association);
        $projectsUrl = route('member.workspace.projects', ['association_id' => $association->id]);
    @endphp
    <header class="dashboard-heading">
        <div>
            <p>Welcome, {{ auth()->user()->first_name }} · {{ $today->format('l, F j, Y') }}</p>
            <h1>{{ $association->name }}</h1>
            <p>{{ $location }} · <strong>{{ $role }}</strong></p>
        </div>
        <button type="button" class="workspace-button workspace-button-secondary" data-user-open="association-details">View Association Details</button>
    </header>
    <x-admin.feedback />
    <section class="field-dashboard-metrics" aria-label="Association overview">
        @foreach ([
            [$memberCount, 'Total Current Members', 'users', $roster],
            [$projectCounts->get(ProjectStatus::Ongoing->value, 0), 'Ongoing Projects', 'folder-kanban', url()->query($projectsUrl, ['status' => ProjectStatus::Ongoing->value])],
            [$upcomingCount, 'Upcoming Activities', 'calendar', route('member.activities', $association)],
            [$projectCounts->get(ProjectStatus::Completed->value, 0), 'Completed Projects', 'clipboard-check', url()->query($projectsUrl, ['status' => ProjectStatus::Completed->value])],
        ] as [$value, $label, $icon, $url])
            <a class="workspace-card field-dashboard-metric dashboard-metric-link" href="{{ $url }}" aria-label="{{ $label }}: {{ number_format($value) }}">
                <div><strong>{{ number_format($value) }}</strong><span>{{ $label }}</span></div>
                <span class="workspace-icon-tile"><x-icon :name="$icon" width="21" height="21" /></span>
            </a>
        @endforeach
    </section>

    <nav aria-label="Quick actions" class="dashboard-shortcuts">
        @foreach ($actions as [$label, $icon, $url])
            <a class="workspace-card" href="{{ $url }}">
                <span class="workspace-icon-tile"><x-icon :name="$icon" width="19" height="19" /></span>
                <strong>{{ $label }}</strong>
            </a>
        @endforeach
    </nav>

    @if (in_array('president', $positions, true))
        @php($open = $association->membership_applications_open)
        <section class="workspace-card field-dashboard-panel-heading member-intake" aria-labelledby="intake-heading">
            <h2 id="intake-heading">Membership Intake</h2>
            <x-admin.status :active="$open">Applications {{ $open ? 'Open' : 'Closed' }}</x-admin.status>
            <button type="button" class="workspace-button field-dashboard-panel-link" data-user-open="intake-confirm">{{ $open ? 'Close' : 'Open' }} Applications</button>
        </section>
        <dialog id="intake-confirm" class="admin-area-dialog" aria-labelledby="intake-question">
            <form method="POST" action="{{ route('membership-applications.open', $association) }}">
                @csrf
                @method('PATCH')
                <input type="hidden" name="open" value="{{ $open ? '0' : '1' }}">
                <div class="admin-area-dialog-body">
                    <h2 id="intake-question">{{ $open ? 'Close' : 'Open' }} applications?</h2>
                    <p>{{ $association->name }}</p>
                    <p>{{ $open ? 'New submissions will stop. Existing applications will be preserved.' : 'Applicants will be able to submit new membership applications.' }}</p>
                    <div class="admin-record-actions">
                        <button type="button" class="workspace-button workspace-button-secondary" data-user-close>Cancel</button>
                        <button class="workspace-button">{{ $open ? 'Close' : 'Open' }} Applications</button>
                    </div>
                </div>
            </form>
        </dialog>
    @endif

    @if ($attentionPages && $attentionPages->total())
        <x-dashboard-attention :attention="$attentionPages->getCollection()" :pending-count="$attentionPages->total()" :attention-pages="$attentionPages" />
    @endif

    <div class="field-dashboard-details">
        <section class="workspace-card" aria-labelledby="association-projects">
            <header class="field-dashboard-panel-heading">
                <h2 id="association-projects">Project Overview</h2>
                <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ $projectsUrl }}">View All Projects</a>
            </header>
            @if ($projects->isEmpty())
                <p class="admin-record-empty">No projects have been registered for this association.</p>
            @else
                <x-admin.record-table label="Association projects" class="field-dashboard-table member-projects">
                    <thead><tr><th scope="col">Project</th><th scope="col">Commodity</th><th scope="col">Status</th><th scope="col">Action</th></tr></thead>
                    <tbody>
                        @foreach ($projects as $project)
                            <tr>
                                <th scope="row">{{ $project->project_name }}</th>
                                <td class="field-dashboard-detail">{{ $project->commodity?->name ?? 'Unavailable' }}</td>
                                <td><x-admin.status :active="$project->workflow_status === ProjectStatus::Ongoing">{{ $project->implementation_status }}</x-admin.status></td>
                                <td><a class="workspace-button workspace-button-secondary" href="{{ route('member.projects.show', $project) }}" aria-label="View Details for {{ $project->project_name }}">View Details</a></td>
                            </tr>
                        @endforeach
                    </tbody>
                </x-admin.record-table>
            @endif
        </section>
        <section class="workspace-card" aria-labelledby="upcoming-heading">
            <header class="field-dashboard-panel-heading">
                <h2 id="upcoming-heading">Upcoming Activities</h2>
                <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ route('member.activities', $association) }}">All Activities</a>
            </header>
            <ul class="field-dashboard-activities">
                @forelse ($upcoming as $activity)
                    <li>
                        <div>
                            <strong>{{ $activity->title }}</strong>
                            <time class="field-dashboard-detail" datetime="{{ $activity->start->toIso8601String() }}">{{ $activity->start->format('M j, Y · g:i A') }}</time>
                            <span class="field-dashboard-detail">{{ $activity->venue ?: 'Venue not specified' }}</span>
                        </div>
                        <x-admin.status>{{ $activity->type }}</x-admin.status>
                    </li>
                @empty
                    <li>No upcoming meetings or trainings.</li>
                @endforelse
            </ul>
        </section>
    </div>
    <section class="workspace-card" aria-labelledby="officers-heading">
        <header class="field-dashboard-panel-heading">
            <h2 id="officers-heading">Association Officers</h2>
            <a class="workspace-button workspace-button-secondary field-dashboard-panel-link" href="{{ $roster }}">View All Members</a>
        </header>
        @include('member.officer-list')
    </section>
    <dialog class="admin-area-dialog member-details" id="association-details" aria-labelledby="details-title">
        <header class="admin-area-dialog-heading">
            <h2 id="details-title">Association Details</h2>
            <button type="button" class="workspace-button workspace-button-secondary" data-user-close aria-label="Close details">×</button>
        </header>
        <div class="admin-area-dialog-body">
            <h2>{{ $association->name }}</h2>
            <p>{{ $location }}</p>
            <dl class="admin-record-facts">
                <div><dt>Established</dt><dd>{{ $association->established_on?->format('M j, Y') ?? 'Not recorded' }}</dd></div>
                <div><dt>Current members</dt><dd>{{ number_format($memberCount) }}</dd></div>
                <div><dt>Member since</dt><dd>{{ $membership->joined_on->format('M j, Y') }}</dd></div>
                <div><dt>Your position</dt><dd>{{ $role }}</dd></div>
            </dl>
            @if (in_array('president', $positions, true))
                <x-association-description :association="$association" :action="route('member.associations.description.update', $association)" />
            @elseif (filled($association->description))
                <h2>Public association description</h2>
                <p class="whitespace-pre-line break-words">{{ $association->description }}</p>
            @endif
            <x-association-cover :association="$association" :editable="in_array('president', $positions, true)" />
            <h2>Current officers</h2>
            @include('member.officer-list')
        </div>
    </dialog>
@endsection
