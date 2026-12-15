@extends('layouts.admin')

@section('title', $association->name)

@section('content')
    <x-admin.page-header :title="$association->name" :back="route('admin.associations.index')" back-label="Back to associations">
        <a class="workspace-button" href="{{ route('admin.projects.create', ['association' => $association->id]) }}">Register project</a>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="association-details-heading">
            <div class="admin-record-panel-heading">
                <h2 id="association-details-heading">Association details</h2>
                @if ($association->established_on)<p>Established {{ $association->established_on->format('M j, Y') }}</p>@endif
            </div>
            @if ($association->acronym !== null)<p>Acronym <strong>{{ $association->acronym }}</strong></p>@endif
            @include('admin.associations.register-details')
            <div class="admin-record-actions admin-record-panel-actions">
                <a class="workspace-button" href="{{ route('admin.associations.members.index', $association) }}"><x-workspace-icon name="members" /> View roster and edit members</a>
                <a href="{{ route('admin.associations.president.edit', $association) }}">Appoint an officer</a>
            </div>
        </section>

        @include('admin.associations.registration-reference-panel', ['referenceRoutes' => 'admin.associations'])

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
