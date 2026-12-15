@extends('layouts.field-officer')

@section('title', $association->name)

@section('content')
    <x-admin.page-header :title="$association->name" :description="$association->barangay->name.', '.$association->barangay->municipality->name"
        :back="route('field-officer.associations.index')" back-label="Back to assigned associations" />
    <x-admin.feedback :validation="false" />

    <div class="admin-record-sections">
        <section class="workspace-card admin-record-panel" aria-labelledby="initial-roster-heading">
            <div class="admin-record-panel-heading">
                <h2 id="initial-roster-heading">Member roster</h2>
                <x-admin.status :active="! $association->initial_roster_pending">
                    {{ $association->initial_roster_pending ? 'Roster pending' : 'Roster available' }}
                </x-admin.status>
            </div>
            @if ($association->initial_roster_pending)
                <p class="admin-record-note">Review and submit at least 15 distinct, valid members to complete the initial roster.</p>
                <a class="workspace-button" href="{{ route('field-officer.associations.roster.create', $association) }}">Import initial roster</a>
            @else
                <a class="workspace-button" href="{{ route('field-officer.associations.members.index', $association) }}">View roster and edit members</a>
            @endif
        </section>

        @include('admin.associations.registration-reference-panel', ['referenceRoutes' => 'field-officer.associations'])
    </div>
@endsection
