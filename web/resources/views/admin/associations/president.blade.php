@extends('layouts.admin')

@section('title', 'Appoint an association officer')

@section('content')
    <x-admin.page-header title="Appoint an association officer" :description="$association->name"
        :back="route('admin.associations.show', $association)" back-label="Back to association" />
    <x-admin.feedback heading="The appointment could not be saved." />

    <section class="workspace-card admin-record-panel" aria-label="Officer appointment">
        <p class="admin-record-note">The appointment takes effect today in Manila. The previous term stays in the association’s history.</p>
        @if ($memberships->isEmpty())
            <p class="admin-record-empty">An officer must come from the current association roster. No eligible members are recorded.</p>
        @else
            <form class="admin-stacked-form" method="POST" action="{{ route('admin.associations.president.update', $association) }}">
                @csrf
                @method('PATCH')
                <x-admin.project-field name="position" label="Officer position" type="select" required>
                    @foreach (\App\Services\AssociationOfficerService::POSITIONS as $position)
                        <option value="{{ $position }}" @selected(old('position', 'president') === $position)>{{ str($position)->replace('_', ' ')->title() }}</option>
                    @endforeach
                </x-admin.project-field>
                <x-admin.project-field name="membership_id" label="Current member" type="select" required>
                    <option value="">Select a current member</option>
                    @foreach ($memberships as $membership)
                        <option value="{{ $membership->id }}" @selected(old('membership_id') == $membership->id)>
                            {{ trim($membership->first_name.' '.$membership->middle_name.' '.$membership->last_name) }} — Member #{{ $membership->id }}
                        </option>
                    @endforeach
                </x-admin.project-field>
                <button class="workspace-button" type="submit">Save appointment</button>
            </form>
        @endif
    </section>
@endsection
