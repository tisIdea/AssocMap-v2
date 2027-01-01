@extends($fieldOfficer ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Member details')
@section('admin-mobile-context', 'Member details')
@section('main-class', 'staff-roster')

@section('content')
    @php
        $associationRoutes = $fieldOfficer ? 'field-officer.associations' : 'admin.associations';
        $name = $membership->full_name;
        $ended = $membership->archived_on || ($membership->ended_on && $membership->ended_on->toDateString() <= $today);
        $active = ! $ended && $membership->joined_on->toDateString() <= $today;
    @endphp

    <x-admin.page-header :title="$name"
        :description="$association->name.' · '.$roles->get($membership->id, 'Member')"
        :back="route($associationRoutes.'.members.index', $association)" back-label="← Back to Roster" class="staff-roster-heading">
        <x-admin.status :active="$active">{{ $active ? 'Active' : ($ended ? 'Ended' : 'Upcoming') }}</x-admin.status>
    </x-admin.page-header>
    <x-admin.feedback :validation="false" />

    <form class="staff-roster-panel staff-member-form" method="POST" action="{{ route($associationRoutes.'.members.update', [$association, $membership]) }}">
        @csrf
        @method('PATCH')
        <header class="staff-roster-panel-heading"><h2>Member Information</h2></header>
        <div class="staff-roster-panel-body">
            <dl class="staff-member-facts">
                <div><dt>First Name</dt><dd>{{ $membership->first_name }}</dd></div>
                <div><dt>Middle Name</dt><dd>{{ $membership->middle_name ?: '—' }}</dd></div>
                <div><dt>Last Name</dt><dd>{{ $membership->last_name }}</dd></div>
                <div><dt>RSBSA Number</dt><dd><code>{{ $membership->rsbsa_number ?? '—' }}</code></dd></div>
                <div><dt>FishR Registration Number</dt><dd><code>{{ $membership->fishr_number ?? '—' }}</code></dd></div>
                <div><dt>Joined On</dt><dd>{{ $membership->joined_on->format('M j, Y') }}</dd></div>
                @if ($membership->ended_on)
                    <div><dt>Ended On</dt><dd>{{ $membership->ended_on->format('M j, Y') }}</dd></div>
                @endif
            </dl>
            <div class="admin-form-grid">
                <x-admin.project-field name="birth_date" label="Birth Date" type="date" :value="$membership->birth_date?->toDateString()" />
                <x-admin.project-field name="sex" label="Sex (optional)" type="select">
                    <option value="">Not recorded</option>
                    @foreach ($sexOptions as $value => $label)
                        <option value="{{ $value }}" @selected(old('sex', $membership->sex) === $value)>{{ $label }}</option>
                    @endforeach
                </x-admin.project-field>
                <x-admin.project-field name="contact_number" label="Contact number" type="tel"
                    :value="$membership->contact_number" :maxlength="$limits['contact_number']"
                    help="Use 0 or +63, with the area code for a landline." />
                <x-admin.project-field name="contact_email" label="Contact email" type="email"
                    :value="$membership->contact_email" :maxlength="$limits['contact_email']" help="Used for activation. Editing this does not change an existing sign-in email." />
                @if ($emailWarning)
                    <p class="staff-member-address" role="status">
                        <strong>Shared or registered email.</strong>
                        {{ $membership->user_id ? 'This account keeps its existing sign-in email.' : 'Activation requires a different personal email and administrator review.' }}
                    </p>
                @endif
                <div class="staff-member-address">
                    <x-admin.project-field name="residential_address" label="Residential address" type="textarea" rows="3"
                        :value="$membership->residential_address" :maxlength="$limits['residential_address']" />
                </div>
            </div>
        </div>
        <footer class="staff-roster-footer staff-member-save">
            @if ($membership->archived_on)
                <p>This archived record is read-only.</p>
            @else
                <button class="workspace-button" type="submit">Save Changes</button>
            @endif
        </footer>
    </form>
@endsection
