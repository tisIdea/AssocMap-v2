@extends(match ($role) {
    'system_admin' => 'layouts.admin',
    'field_officer' => 'layouts.field-officer',
    default => 'layouts.member',
})
@section('title', 'Project issues')
@section('content')
    <p><a href="{{ match ($role) {
        'system_admin' => route('admin.projects.show', $project),
        'field_officer' => route('field-officer.projects.show', $project),
        default => route('member.associations.show', $project->association_id),
    } }}">Back to workspace</a></p>
    <h1>Project issues</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />

    @if ($role === null && $project->acceptsMonitoring())
        @foreach ($secretary ? ['store' => 'Submit a member report', 'log' => 'Log an official issue'] : ['store' => 'Submit a member report'] as $action => $heading)
            <form method="POST" action="{{ route('member.projects.issues.'.$action, $project) }}" class="workspace-card admin-record-panel admin-project-form">
                @csrf
                <h2>{{ $heading }}</h2>
                <x-admin.project-field name="title" :id="'title-'.$action" label="Short title" maxlength="150" required />
                <x-admin.project-field name="description" :id="'description-'.$action" label="Description" type="textarea" maxlength="4000" required />
                <button class="workspace-button">{{ $heading }}</button>
            </form>
        @endforeach
    @endif

    @if ($reports)
        <section class="workspace-card admin-record-panel">
            <h2>{{ $secretary || $role === 'system_admin' ? 'Member reports' : 'Your reports' }}</h2>
            @forelse ($reports as $report)
                <article class="my-4 border-t border-slate-200 pt-4">
                    <h3>{{ $report->title }}</h3>
                    <p>{{ $report->description }}</p>
                    <p>{{ match ($report->status) {
                        'pending' => 'Awaiting review',
                        'dismissed' => 'Dismissed',
                        'duplicate' => 'Linked as a duplicate',
                        default => 'Added to the official issue log',
                    } }}
                    @if ($report->issue_id) &middot; Official issue #{{ $report->issue_id }} {{ $report->issue_resolved_at ? 'resolved' : 'open' }} @endif</p>
                    @if ($report->status === 'dismissed')<p>{{ $report->review_reason }}</p>@endif
                    @if ($secretary && $report->status === 'pending' && $project->acceptsMonitoring())
                        <form method="POST" action="{{ route('member.projects.issues.review', [$project, $report->id]) }}" class="admin-project-form">
                            @csrf
                            @method('PATCH')
                            <x-admin.project-field name="status" :id="'review-'.$report->id" label="Decision" type="select" required>
                                <option value="">Select a decision</option>
                                <option value="logged">Add to issue log</option>
                                <option value="duplicate">Link as duplicate</option>
                                <option value="dismissed">Dismiss</option>
                            </x-admin.project-field>
                            <x-admin.project-field name="issue_id" :id="'issue-'.$report->id" label="Existing issue number (for duplicates)" type="number" min="1" />
                            <x-admin.project-field name="review_reason" :id="'reason-'.$report->id" label="Reason (required for dismissal)" type="textarea" maxlength="4000" />
                            <button class="workspace-button">Save review</button>
                        </form>
                    @endif
                </article>
            @empty
                <p>No reports recorded.</p>
            @endforelse
            <x-admin.record-pagination :records="$reports" label="Report pages" />
        </section>
    @endif

    @if ($issues)
        <section class="workspace-card admin-record-panel">
            <h2>Official issue log</h2>
            @forelse ($issues as $issue)
                <article class="my-4 border-t border-slate-200 pt-4">
                    <h3>#{{ $issue->id }} &middot; {{ $issue->title }}</h3>
                    <p>{{ $issue->description }}</p>
                    <p>{{ $issue->resolved_at ? 'Resolved' : ($issue->investigated_at ? 'Under investigation' : 'Open') }}</p>
                    @if ($issue->corrective_action)<p>{{ $issue->corrective_action }}</p>@endif
                    @if ($issue->resolution)<p>{{ $issue->resolution }}</p>@endif
                    @if ($role === 'field_officer' && !$issue->resolved_at && $project->acceptsMonitoring())
                        <form method="POST" action="{{ route('field-officer.projects.issues.investigate', [$project, $issue->id]) }}" class="admin-project-form">
                            @csrf
                            <x-admin.project-field name="corrective_action" :id="'action-'.$issue->id" label="Corrective action" type="textarea" maxlength="4000" :value="$issue->corrective_action" required />
                            <x-admin.project-field name="resolution" :id="'resolution-'.$issue->id" label="Resolution note" type="textarea" maxlength="4000" />
                            <div class="flex flex-wrap gap-3">
                                <button class="workspace-button">Save investigation</button>
                                <button class="workspace-button" formaction="{{ route('field-officer.projects.issues.resolve', [$project, $issue->id]) }}">Resolve issue</button>
                            </div>
                        </form>
                    @endif
                </article>
            @empty
                <p>No official issues recorded.</p>
            @endforelse
            <x-admin.record-pagination :records="$issues" label="Official issue pages" />
        </section>
    @endif
@endsection
