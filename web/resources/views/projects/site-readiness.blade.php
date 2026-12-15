@extends(match ($role) { 'system_admin' => 'layouts.admin', 'field_officer' => 'layouts.field-officer', default => 'layouts.member' })
@section('title', 'Site readiness')

@section('content')
    <h1>Site readiness</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />
    @if ($role === 'field_officer' && $project->canMapSites())
        <p><a href="{{ route('gis.index', ['project' => $project->id]) }}">Manage map locations</a></p>
    @endif
    @forelse ($sites as $site)
        <section class="workspace-card admin-record-panel">
            <h2>{{ $site->name }}</h2>
            <dl class="admin-record-facts">
                <div><dt>Readiness</dt><dd>{{ ucfirst($site->readiness) }}</dd></div>
                <div><dt>Installation started</dt><dd>{{ $site->installation_started_on ?? '—' }}</dd></div>
                <div><dt>Installation completed</dt><dd>{{ $site->installation_completed_on ?? '—' }}</dd></div>
                @if ($site->readiness_reason)
                    <div><dt>Return reason</dt><dd>{{ $site->readiness_reason }}</dd></div>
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
                    <button class="workspace-button">Save installation</button>
                </form>
            @endif
            @if ($project->acceptsMonitoring() && $role === 'field_officer')
                <form method="POST" action="{{ route('projects.sites.readiness', [$project, $site->id]) }}" class="admin-project-form">
                    @csrf
                    @method('PATCH')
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
        <p>No receiving sites are recorded. Ask the assigned Field Officer to add a map location.</p>
    @endforelse
    <x-admin.record-pagination :records="$sites" label="Receiving sites" />
@endsection
