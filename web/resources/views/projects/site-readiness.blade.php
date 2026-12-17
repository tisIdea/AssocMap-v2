@extends(match ($role) { 'system_admin' => 'layouts.admin', 'field_officer' => 'layouts.field-officer', default => 'layouts.member' })
@section('title', 'Site Progress')

@section('content')
    <h1>Site Progress</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />
    @if ($role !== null && $project->canMapSites())
        <p><a href="{{ $role === 'system_admin' ? route('admin.projects.sites', $project) : route('gis.index', ['project' => $project->id]) }}">Manage map locations</a></p>
    @endif
    @forelse ($sites as $site)
        <section class="workspace-card admin-record-panel">
            <h2>{{ $site->name }}</h2>
            <dl class="admin-record-facts">
                <div><dt>Readiness</dt><dd>{{ match (true) {
                    $site->readiness === 'ready' => 'Ready',
                    $site->readiness === 'returned' => 'Returned',
                    $site->installation_completed_on !== null => 'For Verification',
                    $site->installation_started_on !== null => 'In Progress',
                    default => 'Unverified',
                } }}</dd></div>
                <div><dt>Installation started</dt><dd>{{ $site->installation_started_on ?? '—' }}</dd></div>
                <div><dt>Installation completed</dt><dd>{{ $site->installation_completed_on ?? '—' }}</dd></div>
                @if ($site->readiness_reason)
                    <div><dt>Return reason</dt><dd>{{ $site->readiness_reason }}</dd></div>
                @endif
                @if ($site->verified_on)
                    <div><dt>Verification date</dt><dd>{{ $site->verified_on }}</dd></div>
                @endif
            </dl>
            @if ($project->acceptsMonitoring() && $role === null && ($site->readiness !== 'ready' || $site->installation_started_on === null))
                <form method="POST" action="{{ route('projects.sites.installation', [$project, $site->id]) }}" class="admin-project-form">
                    @csrf
                    @method('PUT')
                    <x-admin.project-field name="installation_started_on" :id="'install-start-'.$site->id" label="Installation start" type="date"
                        :value="$site->installation_started_on" :readonly="$site->installation_started_on !== null" :max="now('Asia/Manila')->toDateString()" required />
                    <x-admin.project-field name="installation_completed_on" :id="'install-complete-'.$site->id" label="Installation completion" type="date"
                        :value="$site->installation_completed_on" :max="now('Asia/Manila')->toDateString()" />
                    <button class="workspace-button">Save installation progress</button>
                </form>
            @endif
            @if ($project->acceptsMonitoring() && $role === 'field_officer')
                <form method="POST" action="{{ route('projects.sites.readiness', [$project, $site->id]) }}" class="admin-project-form">
                    @csrf
                    @method('PATCH')
                    <x-admin.project-field name="verified_on" :id="'verify-date-'.$site->id" label="Verification date"
                        type="date" :value="$site->verified_on ?? now('Asia/Manila')->toDateString()" :max="now('Asia/Manila')->toDateString()" required />
                    <x-admin.project-field name="readiness_reason" :id="'return-reason-'.$site->id" label="Reason for returning this site"
                        type="textarea" maxlength="2000" rows="2" />
                    @if ($site->installation_started_on === null || $site->installation_completed_on !== null)
                        <button class="workspace-button" name="readiness" value="ready">Mark Ready</button>
                    @endif
                    <button class="workspace-button" name="readiness" value="returned">Return site</button>
                </form>
            @endif
        </section>
    @empty
        <p>Project pin pending. Installation materials can still be scheduled.</p>
    @endforelse
    <x-admin.record-pagination :records="$sites" label="Receiving sites" />
@endsection
