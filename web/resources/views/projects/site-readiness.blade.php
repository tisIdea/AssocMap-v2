@extends(match ($role) { 'system_admin' => 'layouts.admin', 'field_officer' => 'layouts.field-officer', default => 'layouts.member' })
@section('title', 'Site Progress')

@section('content')
    <h1>Site Progress</h1>
    <p>{{ $project->project_name }}</p>
    <x-admin.feedback />
    @forelse ($sites as $site)
        <section class="workspace-card admin-record-panel">
            <h2>{{ $site->name }}</h2>
            <dl class="admin-record-facts">
                <div><dt>Site condition</dt><dd>{{ Str::headline($site->readiness) }}</dd></div>
            </dl>
            @php
                $show = match ($role) {
                    'system_admin' => 'admin.projects.show',
                    'field_officer' => 'field-officer.projects.show',
                    default => 'member.projects.show',
                };
            @endphp
            <a href="{{ route($show, ['project' => $project, 'tab' => 'sites', 'site' => $site->id]) }}">View Sites &amp; Units</a>
        </section>
    @empty
        <p>No project sites have been registered.</p>
    @endforelse
    <x-admin.record-pagination :records="$sites" label="Receiving sites" />
@endsection
