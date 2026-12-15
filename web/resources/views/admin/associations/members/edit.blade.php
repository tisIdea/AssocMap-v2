@extends($fieldOfficer ? 'layouts.field-officer' : 'layouts.admin')

@section('title', 'Member details')

@section('content')
    @php($associationRoutes = $fieldOfficer ? 'field-officer.associations' : 'admin.associations')
    <x-admin.page-header title="Member details"
        :description="implode(' ', array_filter([$membership->first_name, $membership->middle_name, $membership->last_name])).' · Member #'.$membership->id.' · '.$association->name"
        :back="route($associationRoutes.'.members.index', $association)" back-label="Back to roster" />
    <x-admin.feedback :validation="false" />

    <form class="workspace-card admin-record-panel" method="POST" action="{{ route($associationRoutes.'.members.update', [$association, $membership]) }}">
        @csrf
        @method('PATCH')
        <fieldset class="admin-form-section">
            <legend>Member profile</legend>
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
                    :value="$membership->contact_email" :maxlength="$limits['contact_email']" help="Used for roster contact only." />
            </div>
            <x-admin.project-field name="residential_address" label="Residential address" type="textarea" rows="3"
                :value="$membership->residential_address" :maxlength="$limits['residential_address']" />
        </fieldset>
        <button class="workspace-button" type="submit">Save member details</button>
    </form>
@endsection
