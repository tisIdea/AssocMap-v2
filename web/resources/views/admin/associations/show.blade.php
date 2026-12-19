@extends('layouts.admin')

@section('title', $association->name)
@section('workspace-context-label', 'Association Management')
@section('admin-mobile-context', 'Association Management')
@section('main-class', 'admin-association-page admin-association-overview')

@section('content')
    @php
        $barangay = $association->barangay;
        $municipality = $barangay->municipality;
        $projectsUrl = route('admin.projects.index', ['association_id' => $association->id, 'attention' => 'active']);
        $rosterUrl = route('admin.associations.members.index', $association);
        $registrationUrl = route('admin.associations.show', [$association, 'edit_registration' => 1]).'#registration-reference';
    @endphp

    <x-admin.page-header :title="$association->name" :description="($association->acronym ? $association->acronym.' · ' : '').$municipality->name.', Barangay '.$barangay->name"
        :back="route('admin.associations.index')" back-label="← Back to Associations" class="admin-association-heading">
        <x-admin.status :active="$activeProjectCount > 0">{{ $activeProjectCount > 0 ? 'Active projects' : 'No active projects' }}</x-admin.status>
        <a class="workspace-button" href="{{ $projectsUrl }}"><x-icon name="folder-kanban" width="18" height="18" /> View Active Projects ({{ number_format($activeProjectCount) }})</a>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

    <div class="admin-record-sections">
        <x-admin.association-overview :association="$association" :active-project-count="$activeProjectCount"
            :commodities="$commodities" :registration-url="$registrationUrl"
            :president-url="route('admin.associations.president.edit', $association)"
            :project-create-url="route('admin.projects.create', ['association' => $association->id])">
            <form method="POST" action="{{ route('admin.associations.description.update', $association) }}" class="mt-6">
                @csrf
                @method('PATCH')
                <label for="association-description" class="block text-sm font-semibold">Public association description</label>
                <p class="mt-1 text-sm">This description will be visible to prospective applicants.</p>
                <textarea id="association-description" name="description" maxlength="2000" rows="4" class="mt-2 block w-full rounded-lg border border-slate-300 p-3" @error('description') aria-invalid="true" aria-describedby="association-description-error" @enderror>{{ old('description', $association->description) }}</textarea>
                @error('description')<p id="association-description-error" role="alert">{{ $message }}</p>@enderror
                <button type="submit" class="workspace-button mt-3">Save description</button>
            </form>
        </x-admin.association-overview>

        <x-admin.association-roster-preview :association="$association" :members="$members" :member-search="$memberSearch"
            :today="$today" :roles="$roles" :account-statuses="$accountStatuses" :roster-url="$rosterUrl"
            :overview-url="route('admin.associations.show', $association)" edit-route="admin.associations.members.edit" />

        @include('admin.associations.registration-reference-panel', [
            'referenceRoutes' => 'admin.associations',
            'openRegistration' => request()->boolean('edit_registration'),
        ])

        <section class="workspace-card admin-record-panel" aria-labelledby="assignments-heading">
            <div class="admin-record-panel-heading"><h2 id="assignments-heading">Field Officer assignments</h2></div>
            <ul class="admin-record-list" role="list">
                @forelse ($assignments as $assignment)
                    <li class="admin-record-row">
                        <strong>{{ $assignment->officer->first_name }} {{ $assignment->officer->last_name }}</strong>
                        <dl class="admin-record-facts">
                            <div><dt>Starts</dt><dd>{{ $assignment->starts_on->format('M j, Y') }}</dd></div>
                            <div><dt>Ends before</dt><dd>{{ $assignment->ends_on?->format('M j, Y') ?? 'Open-ended' }}</dd></div>
                            @if ($assignment->id === $association->currentFieldAssignment?->id)
                                <div><dt>Status</dt><dd><x-admin.status active>Current</x-admin.status></dd></div>
                            @endif
                        </dl>
                    </li>
                @empty
                    <li class="admin-record-empty">No Field Officer assignments recorded.</li>
                @endforelse
            </ul>
            <x-admin.record-pagination :records="$assignments" label="Assignment pages" />
        </section>

        <section class="workspace-card admin-record-panel" aria-labelledby="applications-heading">
            <div class="admin-record-panel-heading">
                <h2 id="applications-heading">New membership applications</h2>
                <x-admin.status :active="(bool) $association->membership_applications_open">{{ $association->membership_applications_open ? 'Accepting applications' : 'Closed to applications' }}</x-admin.status>
            </div>
            <dl class="admin-record-facts">
                @foreach (['submitted' => 'Awaiting verification', 'verified' => 'Awaiting decision', 'approved' => 'Approved', 'declined' => 'Declined'] as $status => $label)
                    <div><dt>{{ $label }}</dt><dd>{{ number_format($applications->get($status, 0)) }}</dd></div>
                @endforeach
            </dl>
            <p class="admin-record-note admin-record-panel-actions">The assigned Field Officer verifies applications. The Association President makes the decision.</p>
        </section>
    </div>
@endsection
