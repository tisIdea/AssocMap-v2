@extends('layouts.field-officer')

@section('title', 'Import initial roster')
@section('main-class', 'staff-roster')

@section('content')
    <x-admin.page-header title="Import Initial Roster" :description="$association->name.' · At least 15 distinct, valid members are required.'"
        :back="route('field-officer.associations.members.index', $association)" back-label="← Back to Member Roster" class="staff-roster-heading">
        <a class="workspace-button workspace-button-secondary" href="{{ route('field-officer.associations.roster.template', $association) }}">Download CSV Template</a>
    </x-admin.page-header>
    <x-admin.feedback heading="Check the roster upload." />

    <form class="staff-roster-panel" method="POST"
        action="{{ route('field-officer.associations.roster.preview', $association) }}" enctype="multipart/form-data">
        @csrf
        <header class="staff-roster-panel-heading"><h2>Upload Member List</h2></header>
        <div class="staff-roster-panel-body">
            <x-admin.project-field name="members_csv" label="Member roster CSV" type="file" accept=".csv,text/csv"
                help="Use the suffix column for name endings such as Jr. or III. Leave it blank if the member has no suffix. Use a UTF-8 CSV up to 2 MB and 1,000 rows. Preserve leading zeroes in identifiers and phone numbers. Use YYYY-MM-DD for birth dates." required />
            <p class="admin-record-note">For position, enter President, Vice President, Secretary, Treasurer, or Member. A blank position defaults to Member.</p>
        </div>
        <footer class="staff-roster-footer staff-member-save">
            <button class="workspace-button" type="submit">Preview Roster</button>
        </footer>
    </form>
@endsection
