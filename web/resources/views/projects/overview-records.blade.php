@switch($tab)
    @case('sites')
        <div class="grid gap-4 xl:grid-cols-2">
            @include('projects.overview-list', ['heading' => 'Sites', 'items' => $records['sites'], 'type' => 'sites', 'empty' => 'No sites have been recorded.'])
            @include('projects.overview-list', ['heading' => 'Production units', 'items' => $records['units'], 'type' => 'units', 'empty' => 'No units have been registered.'])
        </div>
        @break
    @case('issues')
        @if ($issue)
            <section class="workspace-card admin-record-panel">
                <a class="admin-record-name" href="{{ route($showRoute, ['project' => $project, 'tab' => 'issues']) }}">Back to project issues</a>
                <div class="admin-record-panel-heading"><h2>{{ $issue['title'] }}</h2></div>
                <p>{{ ucfirst($issue['status']->value) }} · {{ Str::headline($issue['category']) }} · {{ $issue['incident_on']->format('M j, Y') }}</p>
                <p class="admin-project-description">{{ $issue['description'] }}</p>
                @foreach (['corrective_action' => 'Required action', 'follow_up' => 'Follow-up', 'resolution' => 'Resolution'] as $key => $label)
                    @if ($issue[$key])
                        <h3>{{ $label }}</h3>
                        <p class="admin-project-description">{{ $issue[$key] }}</p>
                    @endif
                @endforeach
                @foreach ($issue['photos'] as $photo)
                    <p><a class="admin-record-name" href="{{ route('projects.issues.evidence', [$project, $issue['id'], $photo]) }}">{{ $photo->caption ?: 'View issue photo' }}</a></p>
                @endforeach
            </section>
        @else
            @include('projects.overview-list', ['heading' => $tabs[$tab], 'items' => $records, 'type' => $tab, 'empty' => 'No issues have been reported.'])
        @endif
        @break
    @case('visits')
        @if ($canRecordVisit)
            <form class="workspace-card workspace-form-card admin-project-form mb-4" method="POST" action="{{ route('field-officer.projects.visits.store', $project) }}">
                @csrf
                <h2>Record a visit</h2>
                <x-admin.project-field name="visit_date" label="Visit date" type="date" required />
                <x-admin.project-field name="observations" label="Observations" type="textarea" required />
                <x-admin.project-field name="recommendations" label="Recommendations" type="textarea" required />
                <x-admin.project-field name="follow_up_date" label="Follow-up date" type="date" />
                <button class="workspace-button" type="submit">Save visit</button>
            </form>
        @endif
        @include('projects.overview-list', ['heading' => 'Your visit reports', 'items' => $records, 'type' => 'visits', 'empty' => 'No visit reports have been recorded.'])
        @break
    @default
        @include('projects.overview-list', ['heading' => $tabs[$tab], 'items' => $records, 'type' => $tab, 'empty' => 'No records on this page.'])
@endswitch
